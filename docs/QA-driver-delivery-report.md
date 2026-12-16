# QA Report: Driver Side and Connected Delivery Flow

Date: 2026-12-05 · Method: code review of the driver flow and everything it touches. The automated tests could not run because the PHP on PATH is 8.2 and the project requires 8.4.1 or newer.

## Scope reviewed
- Driver pages and steps: `DriverDeliveryController` (list, detail, start, arrive, delay, deliver with proof, failed attempt, done)
- Office side: `ShipmentDetailsController::saveDelivery` (assigning a driver, editing a delivery)
- Shipment stage sync: `ShipmentStageService::syncFromDelivery` / `deliveryBlocker`
- Live map (`DeliveryMapController`), proof files (`DeliveryProofController`), client confirmation (`DeliveryConfirmationController`)
- Driver account archiving (`Admin/UserManagementController`)
- Existing tests: `tests/Feature/DriverDeliveryTest.php`

## What works well
- A driver only sees their own deliveries. Other deliveries and archived shipments return 404.
- Each step locks the rows in a transaction and checks the status again, so double-taps are safe.
- The trip can't start until customs, arrival and bills allow it, and the driver is told why.
- Proof of delivery requires a photo, the receiver's name, a real PNG signature and GPS when available. Files are stored privately and only shown to admin, the assigned staff, the client and the assigned driver.
- The client can confirm the delivery only once, and the office and driver are notified.
- The driver is notified when a delivery is assigned to them or removed from them.

## Fix status (2026-12-05)
- **Gaps 1, 2 and 7: FIXED.** After a failed attempt, `Delivery::awaitingReplan()` holds the delivery. The driver can't start it again, and the page explains why. When the office saves the delivery form, it can now keep the status *Scheduled* even though the shipment is at Trucking. That save writes a `rescheduled` event and tells the driver "New attempt planned", which releases the hold. A failed attempt also clears `eta_at`. New test: `test_driver_cannot_restart_after_a_failed_attempt_until_the_office_replans`. It has not run yet because PHP 8.4 is needed.
- **Gap 3: FIXED.** `UserManagementController::ensureNoOpenDeliveries()` refuses to deactivate, archive or change the role of a driver who still has Scheduled or In-transit deliveries. The error message lists the shipment references. New test: `test_driver_with_open_deliveries_cannot_be_deactivated_archived_or_moved_to_another_role`.
- **Gap 4: FIXED.** Only an admin can change the status of a delivered delivery. When an admin does, the proof fields and the client confirmation are cleared on the delivery row; the proof stays in the delivery history. Changing the driver clears the old driver's trip times, ETA and last truck position. The delivery row is now locked while it is saved. Setting *Delivered* from the office without proof is still allowed on purpose.
- **Gap 5: FIXED.** The client is notified only when the status, date, time, address, driver or plate changes.
- **Gap 6: FIXED.** Proof photos and the signature are saved once, before the transaction, and deleted if the step is refused or fails (`withFiles`).
- **Gap 8: FIXED.** `DeliveryMapController::LIVE` is now `['in_transit']`.
- **Gap 9: FIXED.** The position endpoint ignores archived shipments.
- **Gap 10: FIXED.** `lockDelivery` checks again that the delivery belongs to this driver and that the shipment isn't archived.
- **Gap 11: FIXED.** A driver cannot start a delivery scheduled for a later day; the office moves the date first.
- New tests: early start, no leftover files, reassigned driver. Gaps 4 and 5 have no automated test yet, because the office form test needs the full shipment schema.
- **Tests: the full suite passes (295 tests, 17,806 assertions) on PHP 8.5.12**: the same PHP that `start-app.bat` runs the app with. XAMPP's own PHP 8.2 is only on PATH and is not used by the app.

## Gaps found

### HIGH
**1. After a failed attempt, the office cannot reschedule the delivery.**
When the trip starts, the shipment moves to *Trucking*. When the attempt fails, the delivery goes back to *Scheduled*, but the shipment stays at *Trucking* (by design: "a failed attempt never moves the shipment stage"). Then, if the office saves the delivery form with status Scheduled and a new date, `saveDelivery` sees the shipment at Trucking and **forces the status back to In transit** (line 256). The office cannot set a new date for the next attempt.
*Fix:* skip the forced change when the delivery's latest event is `failed`, or move the shipment back from Trucking on a failed attempt.

**2. After a failed attempt, the driver can restart the trip right away without the office.**
The failed delivery is Scheduled with today's or a past date, so it shows up again in the driver's *Today* tab. `start` has no blocker, because the shipment is already at Trucking. The message says "the office will arrange another attempt", but nothing enforces it.
*Fix:* block `start` while the last event is `failed` until the office saves the delivery again, or clear `scheduled_date` on failure.

**3. Archiving a driver leaves their active deliveries assigned to them.**
`UserManagementController` archives the account and signs the driver out, but deliveries with status scheduled or in_transit keep `driver_user_id`. No one can do those steps any more, and the office gets no warning.
*Fix:* block archiving while the driver has open deliveries, or unassign them and notify the assigned staff.

### MEDIUM
**4. The office can change a delivery during the trip or after it is delivered.**
`saveDelivery` accepts any status at any time:
- Delivered → Scheduled keeps `received_by`, the signature, the proof photos and the client confirmation, so the data no longer matches.
- Reassigning the driver while In transit keeps the old `started_at`/`arrived_at` and the last truck position, so the map shows the old driver's location.
- Setting Delivered from the office skips proof of delivery entirely. That may be intended, but it's worth confirming.
*Fix:* lock the delivery form once the status is delivered (admin correction only), and reset the trip fields when the driver changes.

**5. Unassigning a driver (driver set to blank) sends no notice.**
`$oldDriverId` is set only when there is an existing delivery whose driver changed. Setting the driver to blank does count, so the old driver is notified. But the client receives "Delivery details updated" on **every** save, including small edits. That's noisy for clients.

**6. Proof files are written inside a transaction that can retry.**
`deliver` and `fail` save photos and the signature inside `DB::transaction(..., 3)`. If the transaction rolls back or retries, the files stay on disk with no record pointing to them, or are written twice. Over time `storage/app/delivery-proof` collects orphan files.
*Fix:* store the files before the transaction and delete them if it fails.

**7. `eta_at` is not cleared after a failed attempt or delivery.**
The "New arrival time sent" message from an old trip can still show on the next attempt.

### LOW
**8. Status `arrived` is never set.** `DeliveryMapController::LIVE` includes `'arrived'`, but arrival only sets `arrived_at`, so this is dead code. It's harmless.
**9. The position endpoint doesn't check for archived shipments**, unlike the other driver routes. It's minor, because it requires an in-transit delivery.
**10. Small race window:** `ownDelivery` checks the owner, but `lockDelivery` does not check again. If the office reassigns the driver at the same moment, the previous driver's step can still go through.
**11. A driver can start an *Upcoming* (future-dated) delivery early.** Check whether this is allowed.

## Test coverage gaps
The existing tests cover the happy path well. These cases are missing:
- Office rescheduling after a failed attempt (gap 1). Adding this test would fail today.
- Restarting after a failed attempt (gap 2)
- Archiving a driver who has open deliveries (gap 3)
- Office changing Delivered → Scheduled, and reassigning mid-trip (gap 4)

## Environment / deployment note
- `composer.json` dependencies require **PHP 8.4.1 or newer**. Local XAMPP runs 8.2.12, so `php artisan test` fails. On Hostinger, set the PHP version to **8.4** in hPanel, or deployment will fail the same way.

## Suggested priority
1. Gaps 1 and 2 (failed attempt → reschedule loop). These break a real daily workflow.
2. Gap 3 (archiving a driver).
3. Gaps 4 and 6 (data consistency and storage cleanup).
4. Add the missing tests, then run the full suite on PHP 8.4.
