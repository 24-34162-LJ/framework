<?php

/*
 * FILE PURPOSE
 * File   : database/seeders/DemoDataSeeder.php
 * Feature: Demo
 * Purpose: Adds fictional clients, shipments, status history, bills and payments for the demonstration.
 *          Run: php artisan db:seed --class=DemoDataSeeder. Running it twice adds nothing.
 *          Every reference starts with DEMO- so the records are easy to recognise. Sends no notifications.
 */

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DemoDataSeeder extends Seeder
{
    private const CLIENTS = ['Mabini Agri Trading (Demo)', 'Lipa Home Depot Supply (Demo)', 'Taal Electronics (Demo)', 'Calaca Auto Parts (Demo)'];

    private const PORTS = ['Shanghai', 'Singapore', 'Busan', 'Yokohama'];

    private const STAGES = ['Documents received', 'Declaration filed', 'Assessment', 'Duties paid', 'Examination', 'Released/cleared', 'Trucking', 'Delivered'];

    public function run(): void
    {
        if (DB::table('shipments')->where('reference_no', 'like', 'DEMO-%')->exists()) {
            return;
        }

        DB::transaction(function (): void {
            $staffId = DB::table('users')->where('role', 'staff')->where('status', 'active')->value('user_id');
            $adminId = DB::table('users')->where('role', 'admin')->where('status', 'active')->value('user_id');
            $clientIds = [];
            foreach (self::CLIENTS as $i => $name) {
                $clientIds[] = DB::table('clients')->insertGetId([
                    'client_name' => $name, 'contact_person' => 'Demo Contact '.($i + 1),
                    'email' => 'demo'.($i + 1).'@example.com', 'address' => 'Batangas City, Batangas',
                    'status' => 'active', 'created_at' => now()->subMonths(13),
                ]);
            }

            for ($n = 1; $n <= 24; $n++) {
                // The newest 8 are at stages 1 to 8; the older 16 are delivered.
                $stage = $n > 16 ? $n - 17 : 7;
                $created = $n > 16 ? now()->subDays($stage * 2 + 1) : now()->subDays(400 - $n * 22);
                $clientId = $clientIds[$n % 4];
                $eta = $created->copy()->addDay();
                $shipmentId = DB::table('shipments')->insertGetId([
                    'reference_no' => sprintf('DEMO-%04d', $n), 'client_id' => $clientId, 'assigned_staff_id' => $staffId,
                    'mode' => $n % 3 ? 'sea' : 'air', 'bl_awb_no' => sprintf('DEMOBL%06d', $n),
                    'shipper_name' => 'Demo Exporter '.($n % 5 + 1), 'consignee_name' => self::CLIENTS[$n % 4],
                    'port_of_loading' => self::PORTS[$n % 4], 'port_of_discharge' => 'Manila',
                    'total_packages' => 10 + $n * 3, 'total_gross_weight' => 800 + $n * 55,
                    'current_status' => self::STAGES[$stage], 'eta_date' => $eta->toDateString(),
                    'actual_arrival_date' => $stage > 0 ? $eta->toDateString() : null, 'created_at' => $created,
                ]);
                for ($s = 0; $s <= $stage; $s++) {
                    DB::table('shipment_status_updates')->insert([
                        'shipment_id' => $shipmentId, 'stage' => self::STAGES[$s], 'status' => self::STAGES[$s],
                        'updated_by' => $staffId, 'updated_at' => $created->copy()->addHours(6 + $s * 40),
                    ]);
                }
                if ($n > 16) {
                    continue;
                }

                // Older delivered shipments are billed: paid, partly paid or unpaid.
                $amount = 18000 + $n * 750;
                $paid = [$amount, $amount, intdiv($amount, 2), 0][$n % 4];
                $billed = $created->copy()->addDays(14);
                $billingId = DB::table('billings')->insertGetId([
                    'billing_no' => sprintf('DEMO-BL-%04d', $n), 'client_id' => $clientId, 'shipment_id' => $shipmentId,
                    'billing_date' => $billed->toDateString(), 'due_date' => $billed->copy()->addDays(14)->toDateString(),
                    'total_amount' => $amount, 'payment_status' => $paid === 0 ? 'unpaid' : ($paid < $amount ? 'partial' : 'paid'),
                    'created_by' => $staffId, 'created_at' => $billed,
                ]);
                DB::table('billing_items')->insert([
                    'billing_id' => $billingId, 'charge_type' => 'Freight', 'description' => 'Freight charges', 'amount' => $amount,
                ]);
                if ($paid > 0) {
                    DB::table('payments')->insert([
                        'billing_id' => $billingId, 'amount' => $paid, 'payment_date' => $billed->copy()->addDays(5)->toDateString(),
                        'payment_method' => 'Bank transfer', 'reference_no' => sprintf('DEMOPAY%04d', $n),
                        'verification_status' => 'verified', 'verified_by' => $adminId, 'verified_at' => $billed->copy()->addDays(6),
                        'staff_checked_by' => $staffId, 'staff_checked_at' => $billed->copy()->addDays(5), 'recorded_by' => $staffId,
                    ]);
                }
                DB::table('transactions')->insert([
                    'client_id' => $clientId, 'shipment_id' => $shipmentId, 'billing_id' => $billingId,
                    'status' => $paid === $amount ? 'completed' : 'ongoing', 'created_at' => $created,
                    'completed_at' => $paid === $amount ? $billed->copy()->addDays(6) : null,
                ]);
            }
        });
    }
}
