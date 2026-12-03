<?php

/*
 * FILE PURPOSE
 * File   : database/seeders/DefenseDataSeeder.php
 * Feature: Testing / demonstration
 * Purpose: Adds fictional data on top of what is there (changes and deletes nothing): 100 clients with logins
 *          (client101-200@example.com) and 400 shipments over 25 months with customs, deliveries, documents, bills
 *          and payments, spread over the new clients and the active staff.
 *          Run: php artisan db:seed --class=DefenseDataSeeder --force. Running it twice adds nothing.
 *          Sends no messages: every email is @example.com, no phone numbers are stored and SMS is off.
 *          Logins use the password in storage/app/test-accounts.csv and are listed in storage/app/test-accounts-extra.csv.
 */

namespace Database\Seeders;

use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class DefenseDataSeeder extends Seeder
{
    private const STAGES = ['Documents received', 'Declaration filed', 'Assessment', 'Duties paid', 'Examination', 'Released/cleared', 'Trucking', 'Delivered'];

    private const GAP_HOURS = [0, 26, 22, 30, 25, 23, 24, 20]; // hours from the previous stage

    private const PLACES = ['Batangas City', 'Lipa City', 'Tanauan City', 'Taal', 'Calaca City', 'Nasugbu', 'Imus City', 'Dasmarinas City', 'Calamba City', 'Santa Rosa City'];

    private const TRADES = ['Hardware', 'Plastics', 'Packaging', 'Appliances', 'Chemicals', 'Cosmetics', 'Toys', 'Footwear', 'Paper Products', 'Construction Supply'];

    private const FIRST = ['Maria', 'Jose', 'Ana', 'Juan', 'Liza', 'Carlo', 'Grace', 'Mark', 'Joy', 'Paolo'];

    private const LAST = ['Santos', 'Reyes', 'Cruz', 'Bautista', 'Garcia', 'Mendoza', 'Torres', 'Flores', 'Ramos', 'Aquino'];

    private const ORIGINS = [['Shanghai', 'China'], ['Singapore', 'Singapore'], ['Busan', 'South Korea'], ['Yokohama', 'Japan'], ['Hong Kong', 'Hong Kong'], ['Kaohsiung', 'Taiwan']];

    // Documents received once the shipment is at this stage.
    private const DOCS = [1 => ['B/L or AWB', 'Commercial Invoice', 'Packing List'], 2 => ['Import Entry'], 3 => ['Assessment Notice'], 5 => ['Duties Receipt']];

    private int $adminId;

    private string $adminName;

    /** @var list<array{id: int, name: string}> */
    private array $staff = [];

    /** @var array<string, list<string>> path => lines of the sample PDF */
    private array $files = [];

    public function run(): void
    {
        if (DB::table('users')->where('email', 'client101@example.com')->exists()) {
            $this->command?->warn('Defense data is already loaded.');

            return;
        }
        $admin = DB::table('users')->where('role', 'admin')->where('status', 'active')->first() ?? throw new RuntimeException('No active admin account.');
        [$this->adminId, $this->adminName] = [$admin->user_id, $admin->full_name];
        $this->staff = DB::table('users')->where('role', 'staff')->where('status', 'active')->orderBy('user_id')->get()
            ->map(fn ($u) => ['id' => $u->user_id, 'name' => $u->full_name])->all() ?: throw new RuntimeException('No active staff accounts.');
        $password = str_getcsv(file(storage_path('app/test-accounts.csv'))[1], ',', '"', '')[3];
        $hash = Hash::make($password);
        $accounts = [['role', 'name', 'email', 'password']];
        mt_srand(2026);

        DB::transaction(function () use ($hash, $password, &$accounts): void {
            $clients = [];
            for ($n = 0; $n < 100; $n++) {
                $name = self::FIRST[intdiv($n, 10)].' '.self::LAST[($n * 7 + 2) % 10].' '.($n + 101);
                $email = sprintf('client%03d@example.com', $n + 101);
                $company = self::PLACES[$n % 10].' '.self::TRADES[intdiv($n, 10)].' Corp.';
                $created = CarbonImmutable::now()->subDays(780 - $n * 5);
                $status = $n >= 97 ? 'inactive' : 'active';
                $clientId = DB::table('clients')->insertGetId(['client_name' => $company, 'contact_person' => $name, 'email' => $email,
                    'address' => ($n + 10).' Rizal Street, '.self::PLACES[$n % 10], 'tin' => sprintf('900-%03d-%03d-000', $n + 101, ($n * 37) % 1000),
                    'status' => $status, 'created_at' => $created]);
                $userId = DB::table('users')->insertGetId(['full_name' => $name, 'email' => $email, 'password_hash' => $hash, 'role' => 'client',
                    'client_id' => $clientId, 'status' => $status, 'sms_enabled' => 0, 'created_at' => $created]);
                $clients[] = ['id' => $clientId, 'user' => $userId, 'name' => $company, 'created' => $created, 'address' => self::PLACES[$n % 10]];
                $accounts[] = ['client', $name, $email, $password];
            }
            $this->shipments($clients);
            foreach ($this->files as $path => $lines) {
                Storage::disk('local')->put($path, $this->pdf($lines)) || throw new RuntimeException('Cannot write '.$path);
            }
        });
        $handle = fopen(storage_path('app/test-accounts-extra.csv'), 'w');
        foreach ($accounts as $row) {
            fputcsv($handle, $row, ',', '"', '');
        }
        fclose($handle);
    }

    private function shipments(array $clients): void
    {
        // Planned first so reference numbers follow the creation date: 285 delivered, 8 cancelled, 9 on hold, 98 open.
        $plan = [];
        for ($i = 0; $i < 285; $i++) {
            // 16 to 700 days ago, growing volume. The first 12 clients ship often, for the forecast.
            $days = 16 + (int) round(684 * (1 - sqrt(($i + 1) / 286)));
            $plan[] = ['Delivered', CarbonImmutable::now()->subDays($days)->setTime(8 + $i % 9, ($i * 13) % 60), $i % 3 === 0 ? $i % 97 : $i % 12];
        }
        for ($i = 0; $i < 8; $i++) {
            $plan[] = ['Cancelled', CarbonImmutable::now()->subDays(20 + $i * 40)->setTime(9, $i), 20 + $i * 3];
        }
        for ($i = 0; $i < 9; $i++) {
            $plan[] = ['On Hold', CarbonImmutable::now()->subDays(4 + $i % 3)->setTime(9, 10 + $i), 50 + $i * 2];
        }
        for ($i = 0; $i < 98; $i++) {
            $reached = $i % 7;
            $plan[] = [self::STAGES[$reached], CarbonImmutable::now()->subDays($reached + 2 + $i % 2)->setTime(8, $i % 60), $i % 97];
        }
        foreach ($plan as $k => $p) {
            // A shipment cannot be older than its client.
            if ($clients[$p[2]]['created']->gte($p[1])) {
                $plan[$k][2] = $k % 12;
            }
        }
        usort($plan, fn ($a, $b) => $a[1] <=> $b[1]);
        $sequence = [];
        foreach (DB::table('shipments')->where('reference_no', 'like', 'AST-%')->pluck('reference_no') as $ref) {
            if (preg_match('/^AST-(\d{4})-(\d+)$/', $ref, $m)) {
                $sequence[$m[1]] = max($sequence[$m[1]] ?? 0, (int) $m[2]);
            }
        }
        $delivered = 0;
        foreach ($plan as $n => [$final, $created, $clientNo]) {
            $year = $created->format('Y');
            $sequence[$year] = ($sequence[$year] ?? 0) + 1;
            $ref = sprintf('AST-%s-%04d', $year, $sequence[$year]);
            // Skip a number whose document folder was left behind by an earlier, deleted shipment.
            while (Storage::disk('local')->exists('shipment-documents/'.$ref)) {
                $ref = sprintf('AST-%s-%04d', $year, ++$sequence[$year]);
            }
            $delivered += $final === 'Delivered' ? 1 : 0;
            $this->shipment($n + 1, $ref, $final, $created, $clients[$clientNo], $delivered);
        }
    }

    private function shipment(int $n, string $ref, string $final, CarbonImmutable $created, array $client, int $deliveredNo): void
    {
        $reached = match ($final) {
            'On Hold' => 1 + $n % 2, 'Cancelled' => $n % 2, default => array_search($final, self::STAGES, true)
        };
        // A few brand-new shipments are unassigned, to demonstrate assigning.
        $staff = $final === 'Documents received' && $n % 4 === 0 ? null : $this->staff[$n % count($this->staff)];
        $actor = $staff['id'] ?? $this->adminId;
        $mode = ['sea', 'sea', 'sea', 'air'][$n % 4];
        $export = $n % 5 === 0;
        [$port, $country] = self::ORIGINS[$n % 6];
        $home = $mode === 'air' ? 'Manila (NAIA)' : ($n % 3 ? 'Batangas' : 'Manila');
        $partner = $country.' Sample Supplier '.($n % 12 + 1);
        $times = [];
        $at = $created->addHour();
        for ($s = 0; $s <= $reached; $s++) {
            $at = $at->addHours(self::GAP_HOURS[$s]);
            $times[$s] = $at->min(CarbonImmutable::now()->subMinutes(30));
        }
        $last = $times[$reached];
        $today = CarbonImmutable::today();
        $arrival = $reached >= 4 ? $times[3]->startOfDay() : null;
        $eta = $arrival ? $arrival->subDays($n % 3) : ($final === 'Cancelled' ? $created->addDays(4) : $today->addDays(2 + $n % 4));
        $due = in_array($final, ['Delivered', 'Cancelled'], true) ? $created->addDays(14) : $today->addDays(5 + $n % 8);
        if ($final === 'Trucking' && $n % 5 === 0) {
            $due = $today->subDay(); // a few late deliveries, on purpose
        }
        $value = mt_rand(8, 90) * 10000;
        $id = DB::table('shipments')->insertGetId([
            'reference_no' => $ref, 'client_id' => $client['id'], 'assigned_staff_id' => $staff['id'] ?? null,
            'transaction_type' => $export ? 'export' : 'import', 'mode' => $mode, 'bl_awb_no' => ($mode === 'air' ? 'DEMOAWB' : 'DEMOBL').sprintf('%06d', $n),
            'shipper_name' => $export ? $client['name'] : $partner, 'consignee_name' => $export ? $partner : $client['name'],
            'vessel_or_flight' => $mode === 'air' ? 'DM '.(100 + $n % 80) : 'MV Demo Star '.($n % 15 + 1),
            'port_of_loading' => $export ? $home : $port, 'port_of_discharge' => $export ? $port : $home,
            'total_packages' => mt_rand(5, 400), 'total_gross_weight' => $mode === 'air' ? mt_rand(80, 1800) : mt_rand(2000, 22000),
            'measurement_cbm' => $mode === 'air' ? mt_rand(1, 9) : mt_rand(10, 60), 'incoterm' => ['FOB', 'CIF', 'EXW'][$n % 3],
            'invoice_no' => sprintf('INV-%05d', $n), 'currency' => 'PHP', 'invoice_value' => $value, 'current_status' => $final,
            'eta_date' => $eta->toDateString(), 'actual_arrival_date' => $arrival?->toDateString(),
            'first_free_day' => $arrival?->addDay()->toDateString(), 'delivery_due_date' => $due->toDateString(), 'created_at' => $created,
        ]);
        foreach ($times as $s => $time) {
            $this->status($id, self::STAGES[$s], $actor, $time);
        }
        if (! in_array($final, self::STAGES, true)) {
            $last = $last->addHours(3)->min(CarbonImmutable::now()->subMinutes(10));
            $this->status($id, $final, $actor, $last, $final === 'On Hold' ? 'Waiting for client documents' : 'Cancelled by client');
        }
        if ($mode === 'sea') {
            for ($c = 0; $c <= $n % 2; $c++) {
                DB::table('containers')->insert(['shipment_id' => $id, 'container_no' => sprintf('DEMU%07d', $n * 10 + $c),
                    'seal_no' => sprintf('SL%06d', $n * 10 + $c), 'size_type' => $c ? '40HC' : '20GP']);
            }
        }
        $duties = $reached >= 2 ? round($value * 0.12, 2) : 0;
        $lane = $reached >= 4 ? ['green', 'yellow', 'green', 'red', 'orange'][$n % 5] : null;
        if ($reached >= 1) {
            DB::table('customs_processing')->insert(['shipment_id' => $id, 'entry_no' => sprintf('C-%06d', $n), 'declaration_type' => 'Consumption',
                'lodgement_date' => $times[1]->toDateString(), 'customs_value' => $value, 'duties_taxes_amount' => $duties ?: null,
                'duties_paid_date' => $reached >= 3 ? $times[3]->toDateString() : null,
                'assessment_status' => $reached >= 3 ? 'paid' : ($reached === 2 ? 'assessed' : 'pending'), 'examination_lane' => $lane,
                'clearance_date' => $reached >= 5 ? $times[5]->toDateString() : null, 'updated_by' => $actor, 'updated_at' => $last]);
        }
        if ($reached >= 5) {
            DB::table('deliveries')->insert(['shipment_id' => $id, 'trucker' => 'Demo Trucking '.($n % 6 + 1), 'plate_no' => sprintf('DMO %04d', $n),
                'driver_name' => self::FIRST[$n % 10].' '.self::LAST[($n + 5) % 10], 'delivery_address' => 'Warehouse, '.$client['address'],
                'receiving_contact' => 'Receiving desk',
                'scheduled_date' => ($reached >= 6 ? $times[6]->min($due) : $today->addDays(2))->toDateString(), 'scheduled_time' => '09:00:00',
                'delivered_date' => $reached === 7 ? $times[7]->toDateString() : null, 'status' => [5 => 'scheduled', 6 => 'in_transit', 7 => 'delivered'][$reached]]);
        }
        $this->documents($n, $id, $ref, $reached, $final, $actor, $client, $times);
        $billId = $reached >= 2 && $final !== 'Cancelled' ? $this->bill($n, $id, $client, $actor, $duties, $lane, $reached, $final, $times, $deliveredNo) : null;

        $txStatus = match ($final) {
            'Documents received' => 'pending', 'Delivered' => 'completed', 'Cancelled' => 'cancelled', default => 'ongoing'
        };
        $txId = DB::table('transactions')->insertGetId(['client_id' => $client['id'], 'shipment_id' => $id, 'billing_id' => $billId, 'status' => $txStatus,
            'created_at' => $created, 'completed_at' => $final === 'Delivered' ? $last : null]);
        DB::table('transaction_history')->insert(['transaction_id' => $txId, 'event_type' => 'Transaction created', 'description' => 'Transaction created for '.$ref,
            'performed_by' => $actor, 'created_at' => $created]);
        if ($txStatus !== 'pending') {
            DB::table('transaction_history')->insert(['transaction_id' => $txId, 'event_type' => 'Status update', 'description' => 'Transaction is '.$txStatus.' ('.$final.')',
                'performed_by' => $actor, 'created_at' => $last]);
        }
        foreach ([[$created, 'Shipment '.$ref.' created'], [$last, $ref.' is now at '.$final]] as [$when, $text]) {
            DB::table('activity_log')->insert(['activity_type' => 'Shipment Update', 'description' => $text, 'performed_by' => $actor,
                'performed_by_name' => $staff['name'] ?? $this->adminName, 'performed_by_role' => $staff ? 'staff' : 'admin',
                'details_json' => json_encode(['shipment_id' => $id]), 'created_at' => $when]);
        }
        if ($last->gt(now()->subDays(20))) {
            foreach (array_filter([$client['user'], $staff['id'] ?? null]) as $userId) {
                DB::table('notifications')->insert(['user_id' => $userId, 'shipment_id' => $id, 'event_type' => 'status_update', 'title' => 'Shipment '.$ref,
                    'message' => 'Shipment '.$ref.' is now at '.$final.'.', 'created_at' => $last, 'read_at' => $n % 2 ? null : $last->addMinutes(5)]);
            }
        }
    }

    private function bill(int $n, int $shipmentId, array $client, int $actor, float $duties, ?string $lane, int $reached, string $final, array $times, int $deliveredNo): int
    {
        $items = [['Duties and taxes', $duties], ['Brokerage fee', mt_rand(35, 90) * 100], ['Documentation', mt_rand(10, 25) * 100]];
        if ($lane && $n % 2) {
            $items[] = [ucfirst($lane).' lane', ['green' => 500, 'yellow' => 1500, 'orange' => 2500, 'red' => 4000][$lane]];
        }
        if ($reached >= 6) {
            $items[] = ['Trucking', mt_rand(60, 180) * 100];
        }
        $total = round(array_sum(array_column($items, 1)), 2);
        $billed = $times[2]->addHour()->min(CarbonImmutable::now()->subMinutes(20));
        // Released cargo is paid, apart from 7 delivered shipments kept as receivables on purpose.
        $kind = match (true) {
            $final === 'Delivered' && $deliveredNo % 40 === 0 => $deliveredNo % 80 === 0 ? 'unpaid' : 'partial',
            $reached >= 5 => ['paid', 'paid', 'paid', 'installments', 'retry'][$n % 5],
            default => ['unpaid', 'pending', 'partial', 'paid', 'rejected', 'checked'][$n % 6],
        };
        if ($kind === 'checked' && $total < 50000) {
            $kind = 'pending';
        }
        $paid = in_array($kind, ['paid', 'installments', 'retry'], true);
        $id = DB::table('billings')->insertGetId(['billing_no' => 'TMP-'.$n, 'client_id' => $client['id'], 'shipment_id' => $shipmentId,
            'billing_date' => $billed->toDateString(), 'due_date' => $billed->addDays(14)->toDateString(), 'total_amount' => $total,
            'payment_status' => $paid ? 'paid' : ($kind === 'partial' ? 'partial' : 'unpaid'), 'created_by' => $actor, 'created_at' => $billed]);
        $no = sprintf('BL-%s-%06d', $billed->format('Y'), $id);
        DB::table('billings')->where('billing_id', $id)->update(['billing_no' => $no]);
        foreach ($items as [$type, $amount]) {
            DB::table('billing_items')->insert(['billing_id' => $id, 'charge_type' => $type, 'description' => null, 'amount' => $amount]);
        }
        $half = round($total / 2, 2);
        $rows = match ($kind) {
            'paid' => [[$total, 'verified']], 'installments' => [[$half, 'verified'], [round($total - $half, 2), 'verified']],
            'retry' => [[$total, 'rejected'], [$total, 'verified']], 'partial' => [[$half, 'verified']],
            'pending', 'checked' => [[$total, 'pending']], 'rejected' => [[$total, 'rejected']], default => [],
        };
        foreach ($rows as $k => [$amount, $status]) {
            $at = $billed->addHours(4 + $k * 3)->min(CarbonImmutable::now()->subMinutes(15 - $k));
            $big = $amount >= 50000;
            $decided = $status !== 'pending';
            // Large payments need a staff first check, then the administrator. Only assigned staff can be the first check.
            $checked = $actor !== $this->adminId && ($kind === 'checked' || ($decided && $big));
            $path = sprintf('payment-proofs/demo-%05d-%d.pdf', $id, $k + 1);
            $this->files[$path] = ['SAMPLE PAYMENT PROOF (DEMO DATA)', $no, 'Amount PHP '.number_format($amount, 2)];
            DB::table('payments')->insert(['billing_id' => $id, 'amount' => $amount, 'payment_date' => $at->toDateString(),
                'payment_method' => ['Bank transfer', 'Bank transfer', 'E-wallet', 'Check', 'Cash'][($n + $k) % 5], 'reference_no' => sprintf('PAY%06d%d', $n, $k + 1),
                'proof_file_path' => $path, 'verification_status' => $status, 'verified_by' => $decided ? ($big ? $this->adminId : $actor) : null,
                'verified_at' => $decided ? $at->addMinutes(10) : null, 'staff_checked_by' => $checked ? $actor : null,
                'staff_checked_at' => $checked ? $at->addMinutes(5) : null, 'recorded_by' => $client['user']]);
        }
        $staffName = array_column($this->staff, 'name', 'id')[$actor] ?? null;
        DB::table('activity_log')->insert(['activity_type' => 'Billing Change', 'description' => 'Bill '.$no.' created', 'performed_by' => $actor,
            'performed_by_name' => $staffName ?? $this->adminName, 'performed_by_role' => $staffName ? 'staff' : 'admin',
            'details_json' => json_encode(['billing_id' => $id, 'shipment_id' => $shipmentId]), 'created_at' => $billed]);

        return $id;
    }

    private function documents(int $n, int $shipmentId, string $ref, int $reached, string $final, int $actor, array $client, array $times): void
    {
        foreach (self::DOCS as $stage => $types) {
            // At the first stage some documents are in already, waiting for review.
            $early = $reached === 0 && $stage === 1 && $n % 2 === 1 && $final !== 'Cancelled';
            if ($reached < $stage && ! $early) {
                continue;
            }
            foreach ($types as $k => $type) {
                if ($final === 'Delivered' && $n % 60 === 0 && $type === 'Packing List') {
                    continue; // deliberate gap: shows the missing-document check
                }
                $path = 'shipment-documents/'.$ref.'/demo_'.$stage.'_'.($k + 1).'.pdf';
                $lines = ['SAMPLE '.mb_strtoupper($type).' (DEMO DATA)', 'Shipment '.$ref, $client['name']];
                $this->files[$path] = $lines;
                $at = $times[$stage === 1 ? 0 : min($reached, $stage)];
                DB::table('shipment_documents')->insert(['shipment_id' => $shipmentId, 'doc_type' => $type, 'file_path' => $path,
                    'uploaded_by' => $early ? $client['user'] : $actor, 'uploaded_at' => $at, 'source' => $early ? 'client' : 'staff',
                    'review_status' => $early ? 'pending' : 'accepted', 'reviewed_by' => $early ? null : $actor, 'reviewed_at' => $early ? null : $at,
                    'file_hash' => hash('sha256', $this->pdf($lines)), 'original_name' => str_replace('/', '-', $type).'.pdf']);
            }
        }
        if ($final === 'On Hold') {
            DB::table('document_requests')->insert(['shipment_id' => $shipmentId, 'doc_type' => 'Permit (if needed)', 'note' => 'Please upload the import permit.',
                'due_date' => now()->addDays(5)->toDateString(), 'status' => 'open', 'requested_by' => $actor, 'requested_at' => now()->subDay()]);
        }
    }

    private function status(int $shipmentId, string $stage, int $userId, CarbonImmutable $at, ?string $remarks = null): void
    {
        DB::table('shipment_status_updates')->insert(['shipment_id' => $shipmentId, 'stage' => $stage, 'status' => $stage, 'remarks' => $remarks,
            'updated_by' => $userId, 'updated_at' => $at]);
    }

    /** A small valid one-page PDF. */
    private function pdf(array $lines): string
    {
        $stream = 'BT /F1 16 Tf 24 TL 60 760 Td';
        foreach ($lines as $line) {
            $stream .= ' ('.addcslashes($line, '()\\').') Tj T*';
        }
        $stream .= ' ET';
        $objects = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream", '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>'];
        $pdf = "%PDF-1.4\n";
        $offsets = '';
        foreach ($objects as $i => $object) {
            $offsets .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= ($i + 1)." 0 obj\n".$object."\nendobj\n";
        }

        return $pdf."xref\n0 6\n0000000000 65535 f \n".$offsets."trailer << /Size 6 /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
    }
}
