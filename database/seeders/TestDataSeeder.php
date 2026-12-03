<?php

/*
 * FILE PURPOSE
 * File   : database/seeders/TestDataSeeder.php
 * Feature: Testing
 * Purpose: Adds a large fictional data set: 10 staff, 100 clients with logins, 200 shipments with customs,
 *          containers, deliveries, bills, payments and transactions. References start with TEST-.
 *          Run: php artisan db:seed --class=TestDataSeeder. Running it twice adds nothing. Sends no messages:
 *          every email is @example.com and SMS is off.
 *          The shared password is random and saved with the logins in storage/app/test-accounts.csv (not in Git).
 */

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class TestDataSeeder extends Seeder
{
    private const FIRST = ['Maria', 'Jose', 'Ana', 'Juan', 'Liza', 'Carlo', 'Grace', 'Mark', 'Joy', 'Paolo'];

    private const LAST = ['Santos', 'Reyes', 'Cruz', 'Bautista', 'Garcia', 'Mendoza', 'Torres', 'Flores', 'Ramos', 'Aquino'];

    private const PLACES = ['Batangas', 'Lipa', 'Tanauan', 'Taal', 'Calaca', 'Nasugbu', 'Imus', 'Dasmarinas', 'Calamba', 'Laguna'];

    private const TRADES = ['Trading', 'Electronics', 'Auto Parts', 'Home Supply', 'Foods', 'Textiles', 'Machinery', 'Medical Supply', 'Furniture', 'Agri Supply'];

    private const PORTS = ['Shanghai', 'Singapore', 'Busan', 'Yokohama', 'Hong Kong', 'Kaohsiung'];

    private const STAGES = ['Documents received', 'Declaration filed', 'Assessment', 'Duties paid', 'Examination', 'Released/cleared', 'Trucking', 'Delivered'];

    private const CHARGES = ['Freight', 'Handling', 'Documentation', 'Duties and taxes'];

    public function run(): void
    {
        if (DB::table('shipments')->where('reference_no', 'like', 'TEST-%')->exists()) {
            $this->command?->warn('Test data is already loaded.');

            return;
        }

        mt_srand(2026); // same data on every run
        $password = 'Test'.Str::random(10).'7a';
        $hash = Hash::make($password);
        $accounts = [['role', 'name', 'email', 'password']];

        DB::transaction(function () use ($hash, $password, &$accounts): void {
            $adminId = DB::table('users')->where('role', 'admin')->where('status', 'active')->value('user_id');

            $staffIds = [];
            for ($i = 0; $i < 10; $i++) {
                $name = self::FIRST[$i].' '.self::LAST[$i];
                $email = sprintf('staff%02d@example.com', $i + 1);
                $staffIds[] = $this->user($name, $email, $hash, 'staff', null, 400);
                $accounts[] = ['staff', $name, $email, $password];
            }

            $clients = [];
            for ($i = 0; $i < 100; $i++) {
                $company = self::PLACES[$i % 10].' '.self::TRADES[intdiv($i, 10)].' (Test)';
                $name = self::FIRST[intdiv($i, 10)].' '.self::LAST[($i + 3) % 10].' '.($i + 1);
                $email = sprintf('client%03d@example.com', $i + 1);
                $clientId = DB::table('clients')->insertGetId([
                    'client_name' => $company, 'contact_person' => $name, 'email' => $email,
                    'address' => ($i + 10).' Rizal Street, '.self::PLACES[$i % 10], 'status' => 'active',
                    'created_at' => now()->subDays(395 - $i),
                ]);
                $this->user($name, $email, $hash, 'client', $clientId, 395 - $i);
                $clients[] = [$clientId, $company];
                $accounts[] = ['client', $name, $email, $password];
            }

            for ($n = 1; $n <= 200; $n++) {
                // 110 delivered, 6 on hold, 4 cancelled, 80 spread over the seven open stages.
                $final = match (true) {
                    $n <= 110 => 'Delivered', $n <= 116 => 'On Hold', $n <= 120 => 'Cancelled',
                    default => self::STAGES[($n - 121) % 7],
                };
                $reached = in_array($final, ['On Hold', 'Cancelled'], true) ? $n % 4 : array_search($final, self::STAGES, true);
                // One year of delivered shipments, the rest recent.
                $created = $n <= 110 ? now()->subDays(380 - $n * 3) : now()->subDays($reached * 2 + 2 + $n % 5);
                // 8 new shipments have nobody assigned, to test assigning.
                $staffId = $n > 192 ? null : $staffIds[$n % 10];
                $actorId = $staffId ?? $adminId;
                [$clientId, $company] = $clients[($n - 1) % 100];
                $mode = ['sea', 'sea', 'sea', 'air'][$n % 4];
                $eta = $created->copy()->addDays($reached >= 1 ? 1 : 5);

                $shipmentId = DB::table('shipments')->insertGetId([
                    'reference_no' => sprintf('TEST-%04d', $n), 'client_id' => $clientId, 'assigned_staff_id' => $staffId,
                    'transaction_type' => $n % 5 === 0 ? 'export' : 'import', 'mode' => $mode,
                    'bl_awb_no' => sprintf('TESTBL%06d', $n), 'shipper_name' => 'Test Exporter '.($n % 12 + 1),
                    'consignee_name' => $company, 'vessel_or_flight' => $mode === 'air' ? 'TA '.(100 + $n) : 'MV Test '.($n % 15 + 1),
                    'port_of_loading' => self::PORTS[$n % 6], 'port_of_discharge' => $n % 3 ? 'Manila' : 'Batangas',
                    'total_packages' => mt_rand(5, 400), 'total_gross_weight' => mt_rand(200, 24000),
                    'current_status' => $final, 'eta_date' => $eta->toDateString(),
                    'actual_arrival_date' => $reached >= 1 ? $eta->toDateString() : null,
                    // Every ninth open shipment is past its delivery due date.
                    'delivery_due_date' => ($n <= 110 ? $created->copy()->addDays(20) : ($n % 9 ? now()->addDays(10) : now()->subDay()))->toDateString(),
                    'created_at' => $created,
                ]);

                $step = null;
                for ($s = 0; $s <= $reached; $s++) {
                    $step = $created->copy()->addHours(5 + $s * 45);
                    $this->stage($shipmentId, self::STAGES[$s], $actorId, $step);
                }
                if ($final !== self::STAGES[$reached]) {
                    $this->stage($shipmentId, $final, $actorId, $step->copy()->addHours(6), $final === 'On Hold' ? 'Waiting for client documents' : 'Cancelled by client');
                }

                if ($mode === 'sea') {
                    for ($c = 0; $c <= $n % 2; $c++) {
                        DB::table('containers')->insert([
                            'shipment_id' => $shipmentId, 'container_no' => sprintf('TSTU%07d', $n * 10 + $c),
                            'seal_no' => sprintf('SL%06d', $n * 10 + $c), 'size_type' => $c ? '40HC' : '20GP',
                        ]);
                    }
                }
                if ($reached >= 1) {
                    $value = mt_rand(80, 900) * 1000;
                    $day = fn (int $s): ?string => $reached >= $s ? $created->copy()->addHours(5 + $s * 45)->toDateString() : null;
                    DB::table('customs_processing')->insert([
                        'shipment_id' => $shipmentId, 'entry_no' => sprintf('TE-%05d', $n), 'declaration_type' => 'Consumption',
                        'lodgement_date' => $day(1), 'customs_value' => $value,
                        'duties_taxes_amount' => $reached >= 2 ? round($value * 0.12, 2) : null, 'duties_paid_date' => $day(3),
                        'assessment_status' => $reached >= 3 ? 'paid' : ($reached === 2 ? 'assessed' : 'pending'),
                        'examination_lane' => $reached >= 4 ? ['green', 'yellow', 'green', 'red'][$n % 4] : null,
                        'clearance_date' => $day(5), 'updated_by' => $actorId, 'updated_at' => $step,
                    ]);
                }
                if ($reached >= 6) {
                    DB::table('deliveries')->insert([
                        'shipment_id' => $shipmentId, 'trucker' => 'Test Trucking '.($n % 6 + 1), 'plate_no' => sprintf('TST %04d', $n),
                        'driver_name' => self::FIRST[$n % 10].' '.self::LAST[($n + 5) % 10],
                        'delivery_address' => 'Rizal Street, '.self::PLACES[$n % 10], 'receiving_contact' => 'Receiving desk',
                        'scheduled_date' => $step->toDateString(), 'delivered_date' => $final === 'Delivered' ? $step->toDateString() : null,
                        'status' => $final === 'Delivered' ? 'delivered' : 'in_transit',
                    ]);
                }

                $this->money($n, $shipmentId, $clientId, $actorId, $adminId, $final, $step);
                DB::table('activity_log')->insert([
                    'activity_type' => 'Shipment Update', 'description' => sprintf('Shipment TEST-%04d created', $n),
                    'performed_by' => $actorId, 'performed_by_name' => DB::table('users')->where('user_id', $actorId)->value('full_name'),
                    'performed_by_role' => $staffId ? 'staff' : 'admin', 'created_at' => $created,
                ]);
            }
        });

        $file = fopen(storage_path('app/test-accounts.csv'), 'w');
        foreach ($accounts as $row) {
            fputcsv($file, $row, ',', '"', '');
        }
        fclose($file);
    }

    private function user(string $name, string $email, string $hash, string $role, ?int $clientId, int $daysAgo): int
    {
        return DB::table('users')->insertGetId([
            'full_name' => $name, 'email' => $email, 'password_hash' => $hash, 'role' => $role, 'client_id' => $clientId,
            'status' => 'active', 'sms_enabled' => 0, 'created_at' => now()->subDays($daysAgo),
        ]);
    }

    private function stage(int $shipmentId, string $stage, ?int $userId, mixed $at, ?string $remarks = null): void
    {
        DB::table('shipment_status_updates')->insert([
            'shipment_id' => $shipmentId, 'stage' => $stage, 'status' => $stage, 'remarks' => $remarks,
            'updated_by' => $userId, 'updated_at' => $at,
        ]);
    }

    /** Bill, payments and transaction. Delivered shipments are billed; open ones only have a transaction. */
    private function money(int $n, int $shipmentId, int $clientId, ?int $actorId, ?int $adminId, string $final, mixed $step): void
    {
        $billingId = null;
        $paidInFull = false;
        $billed = $step->copy()->addHours(4);
        if ($final === 'Delivered') {
            $items = [];
            foreach (array_slice(self::CHARGES, 0, $n % 3 + 2) as $charge) {
                $items[] = ['charge_type' => $charge, 'description' => $charge.' charges', 'amount' => mt_rand(20, 110) * 100];
            }
            $total = array_sum(array_column($items, 'amount'));
            // 6 of 10 paid, 1 part paid, 1 pending review, 1 rejected, 1 unpaid.
            $kind = $n % 10;
            $paidInFull = $kind < 6;
            $billingId = DB::table('billings')->insertGetId([
                'billing_no' => sprintf('TEST-BL-%04d', $n), 'client_id' => $clientId, 'shipment_id' => $shipmentId,
                'billing_date' => $billed->toDateString(), 'due_date' => $billed->copy()->addDays(14)->toDateString(),
                'total_amount' => $total, 'payment_status' => $paidInFull ? 'paid' : ($kind === 6 ? 'partial' : 'unpaid'),
                'created_by' => $actorId, 'created_at' => $billed,
            ]);
            DB::table('billing_items')->insert(array_map(fn ($item) => ['billing_id' => $billingId] + $item, $items));
            if ($kind !== 9) {
                $status = $kind <= 6 ? 'verified' : ($kind === 7 ? 'pending' : 'rejected');
                $at = $billed->copy()->addDay();
                DB::table('payments')->insert([
                    'billing_id' => $billingId, 'amount' => $kind === 6 ? intdiv($total, 2) : $total, 'payment_date' => $at->toDateString(),
                    'payment_method' => $n % 3 ? 'Bank transfer' : 'Cash', 'reference_no' => sprintf('TESTPAY%05d', $n),
                    'verification_status' => $status, 'verified_by' => $status === 'pending' ? null : $adminId,
                    'verified_at' => $status === 'pending' ? null : $at, 'recorded_by' => $actorId,
                ]);
            }
        }
        $transactionId = DB::table('transactions')->insertGetId([
            'client_id' => $clientId, 'shipment_id' => $shipmentId, 'billing_id' => $billingId,
            'status' => $paidInFull ? 'completed' : ($final === 'Documents received' ? 'pending' : 'ongoing'),
            'created_at' => $step, 'completed_at' => $paidInFull ? $billed->copy()->addDay() : null,
        ]);
        DB::table('transaction_history')->insert([
            'transaction_id' => $transactionId, 'event_type' => 'created', 'description' => 'Transaction created',
            'performed_by' => $actorId, 'created_at' => $step,
        ]);
    }
}
