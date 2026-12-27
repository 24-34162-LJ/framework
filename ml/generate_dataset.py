"""
Synthetic dataset generator for the BAT 402 forecasting project.

Creates shipment-level records shaped like AstraTrack's `shipments` table, so the
notebook's pipeline has to do the same work it would on real data: drop cancelled
shipments, count shipments per client per month, fill empty months, handle missing
values and outliers.

Output (in ml/data/):
  clients.csv    one row per client (profile)
  shipments.csv  one row per shipment

Run:  python generate_dataset.py      (same seed -> same files every time)
"""

from pathlib import Path

import numpy as np
import pandas as pd

SEED = 402
N_CLIENTS = 400
START = "2023-12-01"   # 36 full months: Dec 2023 .. Nov 2026
N_MONTHS = 36

# Philippine import seasonality: Christmas goods arrive Sep-Nov, slow after New Year,
# dip in February (Chinese New Year closes suppliers), slightly slower rainy season.
SEASON = {1: 0.85, 2: 0.78, 3: 0.95, 4: 0.97, 5: 1.00, 6: 0.98,
          7: 0.93, 8: 0.95, 9: 1.10, 10: 1.22, 11: 1.28, 12: 1.05}

# Mix taken from the live database.
IMPORT_PORTS = ["Batangas", "Manila", "Manila (NAIA)", "Subic", "Cebu"]
EXPORT_PORTS = ["Shanghai", "Yokohama", "Kaohsiung", "Busan", "Singapore", "Los Angeles"]
INCOTERMS = ["FOB", "CIF", "CFR", "EXW", "DAP"]

DATA_DIR = Path(__file__).parent / "data"


def make_clients(rng: np.random.Generator) -> pd.DataFrame:
    tiers = rng.choice(["small", "medium", "large"], size=N_CLIENTS, p=[0.5, 0.35, 0.15])
    base = {"small": (1.2, 0.5), "medium": (4.0, 1.2), "large": (11.0, 3.0)}
    rows = []
    for i, tier in enumerate(tiers, start=1):
        mean, sd = base[tier]
        joined = 0 if rng.random() < 0.6 else int(rng.integers(1, 24))
        churned = int(rng.integers(joined + 8, N_MONTHS)) if rng.random() < 0.12 else None
        rows.append({
            "client_id": i,
            "client_name": f"Client {i:03d}",
            "size_tier": tier,
            "base_monthly": round(max(0.4, rng.normal(mean, sd)), 2),
            "yearly_growth": round(rng.normal(0.08, 0.18), 3),        # -0.3 .. +0.45 typical
            "season_strength": round(rng.uniform(0.3, 1.4), 2),        # how much they follow the holiday peak
            "import_share": round(rng.beta(8, 2), 2),                  # about 80% imports
            "sea_share": round(rng.beta(6, 2), 2),                     # about 75% sea freight
            "joined_month": joined,
            "churned_month": churned,
            "created_at": (pd.Timestamp(START) + pd.DateOffset(months=joined)
                           - pd.Timedelta(days=int(rng.integers(5, 40)))).date(),
        })
    return pd.DataFrame(rows)


def monthly_mean(c: pd.Series, m: int, month_num: int) -> float:
    growth = (1 + c.yearly_growth) ** (m / 12)
    season = 1 + (SEASON[month_num] - 1) * c.season_strength
    return c.base_monthly * growth * season


def make_shipments(clients: pd.DataFrame, rng: np.random.Generator) -> pd.DataFrame:
    months = pd.date_range(START, periods=N_MONTHS, freq="MS")
    rows = []
    sid = 1
    for _, c in clients.iterrows():
        for m, month in enumerate(months):
            if m < c.joined_month or (pd.notna(c.churned_month) and m >= c.churned_month):
                continue
            mu = monthly_mean(c, m, month.month)
            # ramp-up for new clients
            if m - c.joined_month < 3:
                mu *= 0.5 + 0.17 * (m - c.joined_month)
            # negative binomial: real counts vary more than Poisson
            k = 3.0
            n = rng.negative_binomial(k, k / (k + mu))
            # rare one-off spikes (project cargo, a big tender) = outliers
            if rng.random() < 0.02:
                n = int(n * rng.uniform(2.5, 4.0)) + 3
            days_in_month = month.days_in_month
            for _ in range(n):
                rows.append(make_one(sid, c, month, days_in_month, rng))
                sid += 1
    return pd.DataFrame(rows)


def make_one(sid, c, month, days_in_month, rng):
    created = month + pd.Timedelta(days=int(rng.integers(0, days_in_month)),
                                   hours=int(rng.integers(7, 19)),
                                   minutes=int(rng.integers(0, 60)))
    is_import = rng.random() < c.import_share
    is_sea = rng.random() < c.sea_share
    tx = "import" if is_import else "export"
    mode = "sea" if is_sea else "air"
    if is_import:
        pod = rng.choice(IMPORT_PORTS[:2] + IMPORT_PORTS[3:], p=[0.55, 0.25, 0.1, 0.1]) if is_sea else "Manila (NAIA)"
        pol = rng.choice(EXPORT_PORTS)
    else:
        pol = rng.choice(["Batangas", "Manila"], p=[0.6, 0.4]) if is_sea else "Manila (NAIA)"
        pod = rng.choice(EXPORT_PORTS)

    if is_sea:
        containers = int(rng.choice([1, 1, 1, 2, 2, 3, 4]))
        size = rng.choice(["20GP", "40HC"], p=[0.75, 0.25])
        weight = containers * rng.uniform(6000, 22000)
        cbm = containers * (rng.uniform(18, 30) if size == "20GP" else rng.uniform(45, 68))
    else:
        containers, size = 0, None
        weight = rng.uniform(80, 2500)
        cbm = weight / rng.uniform(150, 300)

    invoice = round(float(np.exp(rng.normal(11.2, 0.9))), 2)   # USD, median ~73k
    status = "cancelled" if rng.random() < 0.04 else "delivered"
    eta = created + pd.Timedelta(days=int(rng.integers(5, 35) if is_sea else rng.integers(1, 6)))

    rec = {
        "shipment_id": sid,
        "reference_no": f"AT-{created:%y%m}-{sid:05d}",
        "client_id": int(c.client_id),
        "transaction_type": tx,
        "mode": mode,
        "port_of_loading": pol,
        "port_of_discharge": pod,
        "incoterm": rng.choice(INCOTERMS),
        "container_count": containers,
        "container_size": size,
        "total_packages": int(rng.integers(1, 400)),
        "total_gross_weight": round(float(weight), 1),
        "measurement_cbm": round(float(cbm), 2),
        "invoice_value": invoice,
        "currency": "USD",
        "current_status": status,
        "eta_date": eta.date(),
        "created_at": created,
    }
    # missing values, like a real system where fields are left blank
    for col, p in (("total_gross_weight", 0.03), ("measurement_cbm", 0.04),
                   ("invoice_value", 0.02), ("incoterm", 0.05)):
        if rng.random() < p:
            rec[col] = None
    return rec


def main():
    rng = np.random.default_rng(SEED)
    DATA_DIR.mkdir(exist_ok=True)
    clients = make_clients(rng)
    shipments = make_shipments(clients, rng)
    # the notebook only gets what a real system would store: hide the generator's knobs
    clients[["client_id", "client_name", "size_tier", "created_at"]].to_csv(DATA_DIR / "clients.csv", index=False)
    shipments.to_csv(DATA_DIR / "shipments.csv", index=False)
    print(f"{len(clients)} clients, {len(shipments)} shipments -> {DATA_DIR}")


if __name__ == "__main__":
    main()
