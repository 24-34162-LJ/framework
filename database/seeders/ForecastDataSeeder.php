<?php

/*
 * FILE PURPOSE
 * File   : database/seeders/ForecastDataSeeder.php
 * Feature: Testing
 * Purpose: Adds 12 full months of delivered shipments for five test clients so the forecast has a pattern to learn.
 *          References start with FCST-. Run TestDataSeeder first, then:
 *          php artisan db:seed --class=ForecastDataSeeder. Running it twice adds nothing. Sends no messages.
 */

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ForecastDataSeeder extends Seeder
{
    /** Client login => shipments per month, oldest month first. */
    private const MONTHLY = [
        'client001@example.com' => [3, 3, 4, 4, 5, 5, 5, 6, 7, 7, 8, 9],  // growing
        'client002@example.com' => [8, 8, 7, 7, 7, 6, 6, 5, 4, 4, 3, 3],  // shrinking
        'client003@example.com' => [5, 5, 6, 5, 5, 6, 5, 5, 5, 6, 5, 5],  // steady
        'client004@example.com' => [2, 2, 3, 3, 3, 4, 4, 5, 5, 6, 6, 7],  // growing
        'client005@example.com' => [4, 4, 4, 3, 4, 4, 4, 4, 5, 4, 4, 4],  // steady
    ];

    private const STAGES = ['Documents received', 'Declaration filed', 'Assessment', 'Duties paid', 'Examination', 'Released/cleared', 'Trucking', 'Delivered'];

    public function run(): void
    {
        if (DB::table('shipments')->where('reference_no', 'like', 'FCST-%')->exists()) {
            $this->command?->warn('Forecast data is already loaded.');

            return;
        }

        DB::transaction(function (): void {
            $adminId = DB::table('users')->where('role', 'admin')->where('status', 'active')->value('user_id');
            $staff = DB::table('users')->where('role', 'staff')->where('status', 'active')->orderBy('user_id')->pluck('user_id');
            $n = 0;
            foreach (self::MONTHLY as $email => $months) {
                $client = DB::table('users')->join('clients', 'clients.client_id', '=', 'users.client_id')
                    ->where('users.email', $email)->first(['clients.client_id', 'clients.client_name']);
                if (! $client || $staff->isEmpty()) {
                    throw new \RuntimeException('Run TestDataSeeder first.');
                }
                // These clients already trade in the first month.
                DB::table('clients')->where('client_id', $client->client_id)->update(['created_at' => now()->startOfMonth()->subMonths(13)]);

                foreach ($months as $i => $count) {
                    $month = now()->startOfMonth()->subMonths(12 - $i);
                    for ($k = 0; $k < $count; $k++) {
                        // Spread over days 1 to 25, so every shipment is delivered before today.
                        $this->shipment(++$n, $client, $staff[$n % $staff->count()], $adminId, $month->copy()->addDays(intdiv($k * 25, $count))->addHours(8));
                    }
                }
            }
        });
    }

    private function shipment(int $n, object $client, int $staffId, int $adminId, mixed $created): void
    {
        $at = fn (int $stage) => $created->copy()->addHours($stage * 12);
        $eta = $created->copy()->addDay()->toDateString();
        $done = $at(7);

        $id = DB::table('shipments')->insertGetId([
            'reference_no' => sprintf('FCST-%04d', $n), 'client_id' => $client->client_id, 'assigned_staff_id' => $staffId,
            'transaction_type' => 'import', 'mode' => 'sea', 'bl_awb_no' => sprintf('FCSTBL%06d', $n),
            'shipper_name' => 'Test Exporter '.($n % 12 + 1), 'consignee_name' => $client->client_name,
            'port_of_loading' => ['Shanghai', 'Singapore', 'Busan'][$n % 3], 'port_of_discharge' => 'Manila',
            'total_packages' => 20 + $n % 80, 'total_gross_weight' => 900 + $n * 7, 'current_status' => 'Delivered',
            'eta_date' => $eta, 'actual_arrival_date' => $eta,
            'delivery_due_date' => $created->copy()->addDays(10)->toDateString(), 'created_at' => $created,
        ]);
        foreach (self::STAGES as $s => $stage) {
            DB::table('shipment_status_updates')->insert([
                'shipment_id' => $id, 'stage' => $stage, 'status' => $stage, 'updated_by' => $staffId, 'updated_at' => $at($s),
            ]);
        }
        $value = 100000 + $n % 50 * 4000;
        DB::table('customs_processing')->insert([
            'shipment_id' => $id, 'entry_no' => sprintf('FE-%05d', $n), 'declaration_type' => 'Consumption',
            'lodgement_date' => $at(1)->toDateString(), 'customs_value' => $value, 'duties_taxes_amount' => $value * 0.12,
            'duties_paid_date' => $at(3)->toDateString(), 'assessment_status' => 'paid', 'examination_lane' => 'green',
            'clearance_date' => $at(5)->toDateString(), 'updated_by' => $staffId, 'updated_at' => $at(5),
        ]);
        DB::table('deliveries')->insert([
            'shipment_id' => $id, 'trucker' => 'Test Trucking 1', 'driver_name' => 'Test Driver', 'delivery_address' => 'Rizal Street, Batangas',
            'scheduled_date' => $done->toDateString(), 'delivered_date' => $done->toDateString(), 'status' => 'delivered',
        ]);

        $total = 9000 + $n % 20 * 500;
        $billed = $done->copy()->addHours(2);
        $billingId = DB::table('billings')->insertGetId([
            'billing_no' => sprintf('FCST-BL-%04d', $n), 'client_id' => $client->client_id, 'shipment_id' => $id,
            'billing_date' => $billed->toDateString(), 'due_date' => $billed->copy()->addDays(14)->toDateString(),
            'total_amount' => $total, 'payment_status' => 'paid', 'created_by' => $staffId, 'created_at' => $billed,
        ]);
        DB::table('billing_items')->insert(['billing_id' => $billingId, 'charge_type' => 'Freight', 'description' => 'Freight charges', 'amount' => $total]);
        DB::table('payments')->insert([
            'billing_id' => $billingId, 'amount' => $total, 'payment_date' => $billed->toDateString(), 'payment_method' => 'Bank transfer',
            'reference_no' => sprintf('FCSTPAY%05d', $n), 'verification_status' => 'verified', 'verified_by' => $adminId,
            'verified_at' => $billed, 'recorded_by' => $staffId,
        ]);
        $transactionId = DB::table('transactions')->insertGetId([
            'client_id' => $client->client_id, 'shipment_id' => $id, 'billing_id' => $billingId, 'status' => 'completed',
            'created_at' => $created, 'completed_at' => $billed,
        ]);
        DB::table('transaction_history')->insert([
            'transaction_id' => $transactionId, 'event_type' => 'created', 'description' => 'Transaction created',
            'performed_by' => $staffId, 'created_at' => $created,
        ]);
    }
}
