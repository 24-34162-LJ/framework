# BAT 402: Machine learning shipment volume forecast

| File | What it is |
|---|---|
| `forecasting.ipynb` | The project notebook: problem, data pipeline, models, evaluation, model choice, export |
| `BAT402_dataset.xlsx` | The dataset the notebook reads (all sheets in one Excel file) |
| `PROBLEM.md` | Problem statement and impact metrics |
| `generate_dataset.py` | Makes the synthetic dataset in `data/` (fixed seed, same files every run) |
| `data/` | `shipments.csv`, `clients.csv`, `DATA_CARD.md`, and `php_baseline.csv` (current system's forecasts) |
| `php_baseline.php` | Runs the system's current PHP forecaster on the test months, for a fair comparison |
| `models/` | The trained model (`forecast_model.joblib`) and its details (`model_info.json`) |
| `forecast_features.py` | The notebook's feature pipeline, used by the live system |
| `predict.py` | Live prediction: shipment history in (JSON), next month's forecast per client out |
| `check_features.py` | Proves `predict.py` builds exactly the same inputs as the notebook |

## Python packages
`pandas numpy matplotlib scikit-learn xgboost joblib` (and `jupyter` to open the notebook)

## How it connects to AstraTrack
1. `php artisan forecast:ml` reads each client's monthly shipment history from the database
   (cancelled and archived shipments left out), runs `predict.py`, and saves the result in
   `storage/app/ml_forecast.json`.
2. **Reports → Forecasting** and the **Admin Dashboard** show only the model's forecast: the summary,
   the forecast and accuracy cards, the chart point, the "ML forecast" table column and the CSV export.
3. If no forecast has been saved for the current month, the page says so and asks for the command to be run.
4. `start-app.bat` runs the command every time the system starts.

Set `ML_PYTHON` in `.env` if Python is not on the PATH. Run the command again after retraining. It needs Python with the packages above on the same machine as the website.

## In the submission zip
Only two files (plus the video): `forecasting.ipynb` and `BAT402_dataset.xlsx`.
The Excel file has the sheets `about`, `shipments`, `clients` and `php_baseline` (the same data as `data/`).
Put both in one folder and Restart & Run All (about 3 minutes); the notebook saves the model in `models/`.
