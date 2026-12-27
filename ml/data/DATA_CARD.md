# Data card: AstraTrack synthetic shipments

**Synthetic data.** Made by `../generate_dataset.py` (seed 402, so re-running gives identical
files). It is used because the live system has only 151 shipments over 13 months, too few to
train and test a forecasting model.

## Files
| File | Rows | Description |
|---|---|---|
| `clients.csv` | 400 | client_id, client_name, size_tier (small / medium / large), created_at |
| `shipments.csv` | 49,571 | One row per shipment, Dec 2023 – Nov 2026 (36 months), same columns as the system's `shipments` table plus container count and size |

## What it copies from the real system
- About 81% imports, 76% sea freight (real: 79% / 75%)
- Ports: Batangas and Manila for sea, Manila (NAIA) for air
- Containers mostly 20GP (75%), the rest 40HC
- Status values and cancelled shipments (about 4%)

## Patterns built in (what the model should learn)
- **Client size:** small clients book about 1 shipment a month, large ones 10+
- **Trend:** each client grows or shrinks at its own yearly rate
- **Seasonality:** holiday import peak in Sep–Nov, slow January, February dip (Chinese New Year),
  with each client following it more or less strongly
- **Lifecycle:** about 40% of clients join partway through and some stop booking (churn);
  new clients ramp up over their first 3 months
- **Noise:** counts vary more than a simple average (negative binomial)

## Data problems the pipeline must handle
| Problem | Amount |
|---|---|
| Cancelled shipments (must not count as volume) | 4.0% |
| Months with no shipments for a client (must be filled with 0, not dropped) | many, including after a client stops booking |
| Outlier months (one-off project cargo, 2.5–4× normal) | ~2% of client-months |
| Missing values: incoterm 4.9%, CBM 4.1%, gross weight 2.9%, invoice value 1.9% | — |
| container_size is blank for air shipments (expected, not an error) | 24% |

## Summary
- Company total: 412 – 2,190 shipments a month, average 1,322
- Per client per month with shipments: average 5.3, max 122 (an outlier month)
