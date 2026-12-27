"""
Live prediction for AstraTrack's Forecasting page.

Reads monthly shipment history (JSON) on stdin, predicts every client's shipments for the
target month with the trained model, and writes the result (JSON) to stdout.
Called by:  php artisan forecast:ml

Input:
  {"target_month": "2026-12",
   "clients": {"12": {"months": ["2025-03", ...],      # from the client's first month, consecutive
                      "shipments": [..], "imports": [..], "sea": [..], "containers": [..]}}}
Output:
  {"target_month": ..., "model": ..., "calibration_factor": ..., "test_metrics": {...},
   "predictions": {"12": 4.3, ...}}
"""

import json
import sys
from pathlib import Path

import joblib
import numpy as np
import pandas as pd

from forecast_features import FEATURES_CAT, FEATURES_NUM, build_features, flag_outliers

HERE = Path(__file__).parent


def main() -> None:
    payload = json.load(sys.stdin)
    target = pd.Period(payload["target_month"], "M")
    info = json.loads((HERE / "models" / "model_info.json").read_text())
    model = joblib.load(HERE / "models" / "forecast_model.joblib")

    rows = []
    for cid, c in payload["clients"].items():
        months = [pd.Period(m, "M") for m in c["months"]]
        if not months or months[-1] + 1 != target:
            continue
        for i, m in enumerate(months):
            rows.append({"client_id": int(cid), "month": m, "shipments": c["shipments"][i], "imports": c["imports"][i],
                         "sea": c["sea"][i], "containers": c["containers"][i]})
        # the month to predict: its own values are never used as inputs (all features look at earlier months)
        rows.append({"client_id": int(cid), "month": target, "shipments": 0, "imports": 0, "sea": 0,
                     "containers": 0})

    predictions = {}
    if rows:
        monthly = pd.DataFrame(rows)
        features = build_features(flag_outliers(monthly))
        features = features[features["month"] == target]
        if len(features):
            pred = model.predict(features[FEATURES_NUM + FEATURES_CAT]).clip(min=0) * info["calibration_factor"]
            predictions = {str(cid): round(float(p), 2) for cid, p in zip(features["client_id"], pred)}

    json.dump({
        "target_month": str(target),
        "model": info["model"],
        "calibration_factor": info["calibration_factor"],
        "trained_on_months": info["trained_on_months"],
        "test_metrics": info["test_metrics"],
        "current_system_test_metrics": info["current_system_test_metrics"],
        "predictions": predictions,
    }, sys.stdout)


if __name__ == "__main__":
    main()
