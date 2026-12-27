"""
Proves the live pipeline (predict.py + forecast_features.py) builds the same inputs as the notebook.

Feeds predict.py the synthetic history up to May 2026 and asks for June 2026, then rebuilds June 2026
the way the notebook does (from shipments.csv) and compares every feature.
Run:  python check_features.py
"""

import io
import json
import subprocess
import sys
from pathlib import Path

import numpy as np
import pandas as pd

from forecast_features import FEATURES_NUM, build_features, flag_outliers

HERE = Path(__file__).parent
TARGET = pd.Period("2026-06", "M")

s = pd.read_csv(HERE / "data" / "shipments.csv", parse_dates=["created_at"])
s = s[s["current_status"] != "cancelled"]
s["month"] = s["created_at"].dt.to_period("M")
s["is_import"] = (s["transaction_type"] == "import").astype(int)
s["is_sea"] = (s["mode"] == "sea").astype(int)
counts = s.groupby(["client_id", "month"]).agg(shipments=("shipment_id", "size"), imports=("is_import", "sum"),
                                               sea=("is_sea", "sum"), containers=("container_count", "sum"))
all_months = pd.period_range(s["month"].min(), s["month"].max(), freq="M")

# notebook-style monthly table
frames = []
for cid, start in s.groupby("client_id")["month"].min().items():
    idx = pd.MultiIndex.from_product([[cid], all_months[all_months >= start]], names=["client_id", "month"])
    frames.append(counts.reindex(idx, fill_value=0))
monthly = pd.concat(frames).reset_index()
expected = build_features(flag_outliers(monthly))
expected = expected[expected["month"] == TARGET].set_index("client_id")

# what the live command would send: history before June 2026
payload = {"target_month": str(TARGET), "clients": {}}
for cid, g in monthly[monthly["month"] < TARGET].groupby("client_id"):
    payload["clients"][str(cid)] = {"months": [str(m) for m in g["month"]], "shipments": g["shipments"].tolist(),
                                    "imports": g["imports"].tolist(), "sea": g["sea"].tolist(),
                                    "containers": g["containers"].astype(int).tolist()}

# 1. features: rebuild exactly as predict.py does
rows = []
for cid, c in payload["clients"].items():
    for i, m in enumerate(c["months"]):
        rows.append({"client_id": int(cid), "month": pd.Period(m, "M"), "shipments": c["shipments"][i], "imports": c["imports"][i],
                     "sea": c["sea"][i], "containers": c["containers"][i]})
    rows.append({"client_id": int(cid), "month": TARGET, "shipments": 0, "imports": 0, "sea": 0, "containers": 0})
live_monthly = pd.DataFrame(rows)
live = build_features(flag_outliers(live_monthly))
live = live[live["month"] == TARGET].set_index("client_id")

assert set(live.index) == set(expected.index), "different clients"
diff = (live.loc[expected.index, FEATURES_NUM].fillna(-1) - expected[FEATURES_NUM].fillna(-1)).abs().max()
assert (diff < 1e-9).all(), diff[diff >= 1e-9]
print(f"OK: all {len(FEATURES_NUM)} numeric features identical for {len(expected)} clients")
assert (live.loc[expected.index, "size_tier"] == expected["size_tier"]).all(), "client size differs"
print(f"OK: client size identical for all {len(expected)} clients")

# 2. predict.py runs end to end
out = subprocess.run([sys.executable, str(HERE / "predict.py")], input=json.dumps(payload), capture_output=True, text=True, check=True)
result = json.loads(out.stdout)
pred = pd.Series(result["predictions"]).astype(float)
actual = expected[["shipments"]].rename(index=str)["shipments"]
print(f"predict.py returned {len(pred)} predictions; total {pred.sum():.0f} vs actual {actual.sum()} shipments in {TARGET}")
