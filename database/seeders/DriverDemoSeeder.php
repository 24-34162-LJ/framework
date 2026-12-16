<?php

/*
 * FILE PURPOSE
 * File   : database/seeders/DriverDemoSeeder.php
 * Feature: Demo
 * Purpose: Adds 50 fictional deliveries for the driver app, spread around today: stops for today
 *          (one on the way, one arrived), upcoming stops (some after a failed attempt) and delivered
 *          ones with proof of delivery. Each has its own shipment, referenced DRV-0001 to DRV-0050.
 *          Run: php artisan db:seed --class=DriverDemoSeeder. Running it twice adds nothing.
 *          Uses the first active driver account (or the driver whose email is in DRIVER_DEMO_EMAIL).
 *          Sends no notifications.
 */

namespace Database\Seeders;

use Illuminate\Support\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DriverDemoSeeder extends Seeder
{
    private const CLIENTS = ['Mabuhay Foods Corp. (Demo)', 'Laguna Steel Works (Demo)', 'Cavite Garments Inc. (Demo)', 'Batangas Agri Supply (Demo)', 'Pampanga Furniture Co. (Demo)'];

    private const PLACES = [
        'Lot 12 Industrial Ave, Brgy. Canlubang, Calamba, Laguna',
        '88 Gov. Drive, Brgy. Langkaan II, Dasmariñas, Cavite',
        'Km 54 MacArthur Hwy, Brgy. Dau, Mabalacat, Pampanga',
        'Blk 3 LIMA Technology Center, Malvar, Batangas',
        '21 Ortigas Ave Ext, Brgy. Dolores, Taytay, Rizal',
        'Gate 2 First Philippine Industrial Park, Sto. Tomas, Batangas',
        '9 Sampaguita St, Brgy. San Isidro, Cabuyao, Laguna',
        'Warehouse 5, Brgy. Bancal, Carmona, Cavite',
        '115 MacArthur Hwy, Brgy. Malanday, Valenzuela',
        'Unit 4 Sunrise Logistics Hub, Brgy. Tabing Ilog, Marilao, Bulacan',
    ];

    private const RECEIVERS = ['Rosa Santos', 'Mark Villanueva', 'Liza Ramos', 'Jun Mercado', 'Grace Tan', 'Paolo Cruz', 'Ana Dizon', 'Ramon Garcia'];

    private const STAGES = ['Documents received', 'Declaration filed', 'Assessment', 'Duties paid', 'Examination', 'Released/cleared', 'Trucking', 'Delivered'];

    private const FAIL_REASONS = [
        ['receiver_unavailable', 'Receiver out for lunch, guard asked to come back after 1 PM.'],
        ['gate_refused', 'Warehouse closed for inventory today.'],
        ['wrong_address', 'Address points to an old site; client sent the new gate.'],
        ['truck_or_road', 'Flat tire on SLEX, towed to the next exit.'],
        ['refused_cargo', 'Receiver says the PO is not approved yet.'],
    ];

    public function run(): void
    {
        if (DB::table('shipments')->where('reference_no', 'like', 'DRV-%')->exists()) {
            return;
        }
        $driver = DB::table('users')->where('role', 'driver')->where('status', 'active')
            ->when(env('DRIVER_DEMO_EMAIL'), fn ($q, $email) => $q->where('email', $email))
            ->orderBy('user_id')->first();
        if (! $driver) {
            $this->command?->warn('No active driver account. Add a user with the Driver role first.');

            return;
        }

        DB::transaction(function () use ($driver): void {
            $staffId = DB::table('users')->where('role', 'staff')->where('status', 'active')->value('user_id');
            $trucker = $driver->trucking_company ?: 'Southline Trucking Services';
            $plate = $driver->plate_no ?: 'NBC 4821';
            $clientIds = [];
            foreach (self::CLIENTS as $i => $name) {
                $clientIds[] = DB::table('clients')->where('client_name', $name)->value('client_id') ?? DB::table('clients')->insertGetId([
                    'client_name' => $name, 'contact_person' => self::RECEIVERS[$i], 'email' => 'driverdemo'.($i + 1).'@example.com',
                    'address' => self::PLACES[$i], 'status' => 'active', 'created_at' => now()->subMonths(6),
                ]);
            }

            $today = now()->startOfDay();
            for ($n = 1; $n <= 50; $n++) {
                // 1-8: today (1 on the way, 2 arrived), 9-22: upcoming (every third after a failed try), 23-50: delivered.
                [$kind, $date] = match (true) {
                    $n <= 8 => ['today', $today->copy()],
                    $n <= 22 => ['upcoming', $today->copy()->addDays(intdiv($n - 9, 2) + 1)],
                    default => ['delivered', $today->copy()->subDays(intdiv($n - 23, 1) % 27)],
                };
                $time = sprintf('%02d:%02d', 7 + $n % 10, [0, 15, 30, 45][$n % 4]);
                $status = match (true) {
                    $kind === 'delivered' => 'delivered',
                    $n === 1 || $n === 2 => 'in_transit',
                    default => 'scheduled',
                };
                $stage = match ($status) { 'delivered' => 7, 'in_transit' => 6, default => 5 };
                $created = $date->copy()->subDays(12 + $n % 9);
                $clientId = $clientIds[$n % 5];
                $receiver = self::RECEIVERS[$n % 8];
                $address = self::PLACES[$n % 10];
                $phone = '0917'.str_pad((string) (5550100 + $n), 7, '0', STR_PAD_LEFT);

                $shipmentId = DB::table('shipments')->insertGetId([
                    'reference_no' => sprintf('DRV-%04d', $n), 'client_id' => $clientId, 'assigned_staff_id' => $staffId,
                    'mode' => 'sea', 'bl_awb_no' => sprintf('DRVBL%06d', $n), 'shipper_name' => 'Demo Exporter '.($n % 6 + 1),
                    'consignee_name' => self::CLIENTS[$n % 5], 'port_of_loading' => ['Shanghai', 'Busan', 'Singapore', 'Kaohsiung'][$n % 4],
                    'port_of_discharge' => 'Manila', 'total_packages' => 20 + $n * 4, 'total_gross_weight' => 1500 + $n * 120,
                    'current_status' => self::STAGES[$stage], 'eta_date' => $created->copy()->addDays(5)->toDateString(),
                    'actual_arrival_date' => $created->copy()->addDays(5)->toDateString(), 'created_at' => $created,
                ]);
                for ($s = 0; $s <= $stage; $s++) {
                    DB::table('shipment_status_updates')->insert([
                        'shipment_id' => $shipmentId, 'stage' => self::STAGES[$s], 'status' => self::STAGES[$s],
                        'updated_by' => $staffId, 'updated_at' => $created->copy()->addHours(6 + $s * 30),
                    ]);
                }
                // Cleared customs, so the shipment may move on to Trucking when the driver starts the trip.
                DB::table('customs_processing')->insert([
                    'shipment_id' => $shipmentId, 'entry_no' => sprintf('C-DRV%06d', $n), 'declaration_type' => 'Consumption',
                    'lodgement_date' => $created->copy()->addDays(5)->toDateString(), 'customs_value' => 250000 + $n * 9000,
                    'duties_taxes_amount' => 32000 + $n * 1100, 'assessment_status' => 'paid',
                    'duties_paid_date' => $created->copy()->addDays(7)->toDateString(), 'examination_lane' => $n % 4 ? 'green' : 'yellow',
                    'clearance_date' => $created->copy()->addDays(9)->toDateString(), 'updated_by' => $staffId, 'updated_at' => $created->copy()->addDays(9),
                ]);
                for ($c = 1; $c <= 1 + $n % 3; $c++) {
                    DB::table('containers')->insert([
                        'shipment_id' => $shipmentId, 'container_no' => sprintf('DRVU%07d', $n * 10 + $c),
                        'seal_no' => sprintf('SL%06d', $n * 10 + $c), 'size_type' => $c % 2 ? '40HC' : '20GP',
                    ]);
                }

                $at = Carbon::parse($date->toDateString().' '.$time);
                $started = $status === 'scheduled' ? null : $at->copy()->subMinutes(70);
                $arrived = ($status === 'delivered' || $n === 2) ? $at->copy()->subMinutes(5) : null;
                $delivered = $status === 'delivered' ? $at->copy()->addMinutes(25) : null;
                $deliveryId = DB::table('deliveries')->insertGetId([
                    'shipment_id' => $shipmentId, 'trucker' => $trucker, 'plate_no' => $plate, 'driver_name' => $driver->full_name,
                    'driver_user_id' => $driver->user_id, 'delivery_address' => $address, 'receiving_contact' => $receiver.' · '.$phone,
                    'scheduled_date' => $date->toDateString(), 'scheduled_time' => $time, 'status' => $status,
                    'delivered_date' => $delivered?->toDateString(), 'started_at' => $started, 'arrived_at' => $arrived,
                    'delivered_at' => $delivered, 'received_by' => $delivered ? $receiver : null,
                    'pod_lat' => $delivered ? 14.2 + ($n % 10) / 100 : null, 'pod_lng' => $delivered ? 121.05 + ($n % 7) / 100 : null,
                    'pod_remarks' => $delivered && $n % 5 === 0 ? 'Two cartons dented, noted on the delivery receipt.' : null,
                    // The truck on the way (stop 1) shows on the live map, near Imus, Cavite.
                    'last_lat' => $n === 1 ? 14.3712 : null, 'last_lng' => $n === 1 ? 120.9405 : null,
                    'last_located_at' => $n === 1 ? now() : null,
                ]);

                $event = fn (string $type, Carbon $when, array $extra = []) => DB::table('delivery_events')->insert($extra + [
                    'delivery_id' => $deliveryId, 'shipment_id' => $shipmentId, 'user_id' => $driver->user_id, 'type' => $type,
                    'lat' => 14.2 + ($n % 10) / 100, 'lng' => 121.05 + ($n % 7) / 100, 'created_at' => $when,
                ]);
                // Upcoming stops 9, 12, 15... had a failed attempt (the first two of them today).
                if ($kind === 'upcoming' && ($n - 9) % 3 === 0) {
                    $failAt = $n <= 12 ? now()->subHours(13 - $n) : $date->copy()->subDays(2)->setTime(10, 30);
                    [$reason, $note] = self::FAIL_REASONS[$n % 5];
                    $event('started', $failAt->copy()->subMinutes(60));
                    $event('failed', $failAt, ['reason' => $reason, 'note' => $note, 'photos' => '[]']);
                }
                if ($started) {
                    $event('started', $started);
                }
                if ($arrived) {
                    $event('arrived', $arrived);
                }
                if ($delivered) {
                    $event('delivered', $delivered, ['photos' => '[]', 'note' => $n % 5 === 0 ? 'Two cartons dented, noted on the delivery receipt.' : null]);
                }
            }
        });
    }
}
