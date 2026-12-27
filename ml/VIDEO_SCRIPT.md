# 5-minute video script: Shipment Volume Forecasting for AstraTrack

**Before recording**
1. Run `start-app.bat` and wait about 10 seconds (it also refreshes the ML forecast).
2. Log in as admin. Open **Reports → Forecasting** in one tab and the **Admin Dashboard** in another.
3. Open `ml/forecasting.ipynb` in Jupyter or VS Code, already run (outputs visible).
4. Close other windows; zoom the browser to about 110% so numbers are readable.

Total: about 5:00. Times are targets; speak at a normal pace.

---

## 1. Problem and objectives (0:00 – 0:40)
**Show:** notebook title and Section 1.

> "Our system, AstraTrack, manages import and export shipments for a freight forwarder.
> The team doesn't know how many shipments each client will book next month, so trucks, containers
> and staff are planned by guesswork. In the September-to-November holiday season, shipments wait for
> trucks and pay demurrage; in slow months, trucks sit idle.
> Our objective: train a machine learning model that predicts each client's shipments for next month,
> and put it inside AstraTrack. We measure it by MAE, the average number of shipments the forecast is off by,
> and by the error in the company's monthly total."

## 2. Data and pipeline (0:40 – 1:50)
**Show:** Section 2 charts, then 3.2, 3.3 outlier chart, 3.4 feature table, 3.6 "All leakage checks passed".

> "Our live database has only 151 shipments over 13 months, too little to train fairly, so we generated
> a synthetic dataset that copies our real tables and mix: about 80% imports, 75% sea freight, Batangas and Manila ports.
> It has 49,571 shipments for 400 clients over 3 years, with growth, a holiday peak, and real data problems.
> Client size isn't stored in our database, so both the notebook and the system work it out the same way,
> from each client's average shipments in earlier months.
>
> The pipeline removes cancelled shipments, fills missing values, and builds one row per client per month,
> filling empty months with zero. Outliers, one-off spikes, are detected from each client's previous 12 months
> and capped in the inputs only. Features are lags, rolling averages, same month last year, season and client profile,
> all built from earlier months only. We split by time, train before June 2026, test June to November,
> and these automatic checks prove there's no data leakage."

## 3. Models and results (1:50 – 3:10)
**Show:** Section 4 baseline table → 5 tuning output → 5.3 bias table → 6.1 results table and total chart.

> "First, the baselines we must beat, including the formula our system used before: MAE 3.17.
> We trained Ridge regression, random forest and XGBoost, and tuned each with time-ordered cross-validation.
> Tuning mattered most for XGBoost: it went from the worst model to second best, 13% better.
>
> We also checked bias: all three predicted a little too low, Ridge about 6%, which would under-book trucks.
> We measured that on the cross-validation folds only and corrected it.
>
> On the test months the final model, tuned Ridge regression, has MAE 2.87, about 9% lower than the old formula, and it beats it
> on all four metrics."

## 4. Model defense and limits (3:10 – 3:50)
**Show:** 6.2 error tables, 6.3 feature importance, 6.5 defense text.

> "Why Ridge: lowest cross-validation error, beats the current system on every metric, simple to explain, and predicts in under a millisecond.
> Random forest was close and more stable, so it's our backup; on the test months it was even slightly better, within the noise.
> Honest limits: one-off spikes can't be predicted by any method; on normal months our error is 10% lower.
> The company-total error is about 5%, under our 10% target, and real accuracy must be re-checked on real data."

## 5. Integration demo (3:50 – 4:45)
**Show:** Section 7 diagram briefly → switch to the browser.

> "Here's the model inside AstraTrack. When the system starts, a Laravel command reads every client's
> history from the database, runs our Python model, and saves next month's forecast."

**Show:** Reports → Forecasting. Point at each:
- the summary sentence and the **December forecast** card ("machine learning model, Ridge")
- the **Model accuracy** card (±2.87, 9% better than the old formula)
- the chart: actual bars and the **orange ML forecast point**
- pick one client in the **Chart** menu and click Update
- the table's **ML forecast** column, then **Export CSV**

**Show:** Admin Dashboard forecast card.

> "The same forecast appears on the admin dashboard, so the owner sees next month's volume and truck trips the moment they log in."

## 6. Recommendation (4:45 – 5:00)
> "We recommend AstraTrack plan from this forecast with a 10% buffer in peak season, let staff flag known big shipments,
> and retrain the model monthly. Thank you."

---

**Tips:** record the browser and notebook at the same zoom; cut pauses while cells scroll; keep the final file under the size limit
(1080p MP4 is enough).
