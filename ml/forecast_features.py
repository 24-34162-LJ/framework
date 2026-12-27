"""
Feature pipeline used by the live system (predict.py).

These functions are the same as Section 3 of forecasting.ipynb (flag_outliers and build_features),
so the model sees inputs built exactly the way it was trained, including client size, which both
compute from past months. check_features.py proves they match the notebook on the training data.
"""

import numpy as np
import pandas as pd

FEATURES_NUM = ["lag_1", "lag_2", "lag_3", "lag_12", "has_lag_12", "roll_mean_3", "roll_mean_6",
                "roll_std_6", "trend_3_vs_6", "months_active", "month_sin", "month_cos",
                "import_share", "sea_share", "containers_per_shipment"]
FEATURES_CAT = ["size_tier", "month_num"]
SIZE_BINS, SIZE_LABELS = [-np.inf, 2.5, 8.0, np.inf], ["small", "medium", "large"]


def flag_outliers(monthly: pd.DataFrame, window: int = 12, k: float = 4.0, min_spread: float = 2.0) -> pd.DataFrame:
    m = monthly.sort_values(["client_id", "month"]).copy()
    g = m.groupby("client_id")["shipments"]
    past = g.shift(1)
    med = past.groupby(m["client_id"]).transform(lambda s: s.rolling(window, min_periods=4).median())
    mad = (past - med).abs().groupby(m["client_id"]).transform(lambda s: s.rolling(window, min_periods=4).median())
    upper = med + k * np.maximum(mad, min_spread)
    m["is_outlier"] = (m["shipments"] > upper).astype(int)
    m["shipments_capped"] = np.where(m["is_outlier"] == 1, np.ceil(upper), m["shipments"])
    return m


def build_features(monthly: pd.DataFrame) -> pd.DataFrame:
    df = monthly.sort_values(["client_id", "month"]).copy()
    g = df.groupby("client_id")
    hist = g["shipments_capped"]

    for k in (1, 2, 3, 12):
        df[f"lag_{k}"] = hist.shift(k)
    past = hist.shift(1)
    roll = lambda s, w, f: s.groupby(df["client_id"]).transform(lambda x: getattr(x.rolling(w, min_periods=1), f)())
    df["roll_mean_3"] = roll(past, 3, "mean")
    df["roll_mean_6"] = roll(past, 6, "mean")
    df["roll_std_6"] = roll(past, 6, "std").fillna(0)
    df["trend_3_vs_6"] = (df["roll_mean_3"] + 0.5) / (df["roll_mean_6"] + 0.5)
    df["has_lag_12"] = df["lag_12"].notna().astype(int)
    df["months_active"] = g.cumcount()

    for col in ("shipments", "imports", "sea", "containers"):
        df[f"cum_{col}"] = g[col].transform(lambda x: x.shift(1).expanding().sum())
    denom = df["cum_shipments"].replace(0, np.nan)
    df["import_share"] = (df["cum_imports"] / denom).fillna(0.8)
    df["sea_share"] = (df["cum_sea"] / denom).fillna(0.75)
    df["containers_per_shipment"] = (df["cum_containers"] / denom).fillna(0)

    month_num = df["month"].dt.month
    df["month_num"] = month_num
    df["month_sin"] = np.sin(2 * np.pi * month_num / 12)
    df["month_cos"] = np.cos(2 * np.pi * month_num / 12)

    # client size from past months only (the database has no size field)
    past_avg = g["shipments"].transform(lambda x: x.shift(1).expanding().mean())
    df["size_tier"] = pd.cut(past_avg, bins=SIZE_BINS, labels=SIZE_LABELS).astype(str)

    df = df[df["months_active"] >= 1]
    return df.drop(columns=[c for c in df.columns if c.startswith("cum_")]).reset_index(drop=True)

