<?php

/*
 * FILE PURPOSE
 * File   : tests/Feature/ShipmentSplitTest.php
 * Feature: Testing - Shipments
 * Purpose: Tests that a combined PDF is cut into separate documents when the shipment is saved.
 */

namespace Tests\Feature;

use App\Models\User;
use App\Services\NotificationService;
use App\Services\PdfSplitter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ShipmentSplitTest extends TestCase
{
    private User $admin;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $tables = [
            'users' => ['user_id', ['full_name', 'email', 'password_hash', 'role', 'client_id', 'status', 'remember_token']],
            'clients' => ['client_id', ['client_name', 'contact_person', 'email', 'phone', 'address', 'tin', 'status']],
            'shipments' => ['shipment_id', ['reference_no', 'client_id', 'assigned_staff_id', 'transaction_type', 'mode', 'bl_awb_no', 'shipper_name', 'consignee_name', 'vessel_or_flight', 'port_of_loading', 'port_of_discharge', 'hs_code', 'incoterm', 'invoice_no', 'remarks', 'currency', 'current_status', 'archived_at', 'created_at', 'updated_at']],
            'shipment_status_updates' => ['update_id', ['shipment_id', 'stage', 'status', 'remarks', 'updated_by', 'created_at', 'updated_at']],
            'shipment_documents' => ['document_id', ['shipment_id', 'doc_type', 'file_path', 'remarks', 'uploaded_by', 'file_hash', 'original_name', 'source', 'review_status', 'replaces_document_id', 'superseded_at', 'uploaded_at', 'archived_at']],
            'transactions' => ['transaction_id', ['client_id', 'shipment_id', 'status', 'created_at', 'updated_at']],
            'transaction_history' => ['history_id', ['transaction_id', 'event_type', 'description', 'performed_by', 'created_at']],
            'activity_log' => ['activity_id', ['activity_type', 'description', 'performed_by', 'performed_by_name', 'performed_by_role', 'details_json', 'created_at']],
        ];
        foreach ($tables as $name => [$key, $columns]) {
            Schema::create($name, function (Blueprint $table) use ($key, $columns): void {
                $table->increments($key);
                foreach ($columns as $column) {
                    $table->string($column)->nullable();
                }
            });
        }
        foreach (['admin', 'staff'] as $role) {
            DB::table('users')->insert(['full_name' => $role, 'email' => $role.'@example.com', 'role' => $role, 'status' => 'active', 'password_hash' => 'x']);
        }
        $this->admin = User::query()->where('role', 'admin')->firstOrFail();
        $this->staff = User::query()->where('role', 'staff')->firstOrFail();
        $this->mock(NotificationService::class)->shouldIgnoreMissing();
    }

    private function pdf(int $pages): string
    {
        $kids = implode(' ', array_map(fn (int $n): string => ($n + 2).' 0 R', range(1, $pages)));
        $pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Count $pages/Kids[$kids]>>endobj\n";
        foreach (range(1, $pages) as $n) {
            $pdf .= ($n + 2).' 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 '.(100 + $n)." 200]>>endobj\n";
        }

        return $pdf."trailer<</Root 1 0 R>>\n%%EOF\n";
    }

    private function saveShipment(array $documents): TestResponse
    {
        Storage::fake('local');
        // A closed file on disk, like a real upload (the fake one stays locked on Windows).
        $path = Storage::disk('local')->path('packet-upload.pdf');
        file_put_contents($path, $this->pdf(4));

        return $this->actingAs($this->admin)->post(route('shipments.add.store'), [
            'data' => json_encode(['client_id' => 'new', 'transaction_type' => 'import', 'mode' => 'sea', 'bl_awb_no' => 'BL1', 'consignee_name' => 'BGS', 'documents' => $documents]),
            'assigned_staff_id' => $this->staff->user_id,
            'file' => new UploadedFile($path, 'packet.pdf', 'application/pdf', null, true),
        ]);
    }

    private function needsQpdf(): void
    {
        if (! Process::run([config('services.qpdf.path'), '--version'])->successful()) {
            $this->markTestSkipped('qpdf is not installed.');
        }
    }

    public function test_packet_is_split_and_the_original_kept(): void
    {
        $this->needsQpdf();
        $this->saveShipment([
            ['type' => 'Import Entry', 'title' => 'SAD', 'first_page' => '1', 'last_page' => '3'],
            ['type' => 'Packing List', 'title' => '../evil', 'first_page' => '4', 'last_page' => '4'],
        ])->assertOk()->assertJson(['split_count' => 2, 'warning' => null]);
        $rows = DB::table('shipment_documents')->orderBy('document_id')->get();
        $this->assertSame(['Complete Packet', 'Import Entry', 'Packing List'], $rows->pluck('doc_type')->all());
        $splitter = app(PdfSplitter::class);
        $this->assertSame([4, 3, 1], $rows->map(fn ($row): int => $splitter->pageCount(Storage::disk('local')->path($row->file_path)))->all());
        $this->assertStringNotContainsString('..', $rows[2]->file_path);
    }

    public function test_bad_pages_are_refused_before_saving(): void
    {
        $this->needsQpdf();
        $this->saveShipment([['type' => 'Packing List', 'first_page' => 4, 'last_page' => 5]])->assertStatus(422);
        $this->saveShipment([['type' => 'Packing List', 'first_page' => '10', 'last_page' => '9']])->assertStatus(422);
        $this->saveShipment([['type' => 'Packing List', 'first_page' => '1,z', 'last_page' => 2]])->assertStatus(422);
        $this->assertSame(0, DB::table('shipments')->count());
    }

    public function test_missing_qpdf_keeps_the_whole_pdf(): void
    {
        config(['services.qpdf.path' => 'no-such-qpdf']);
        $response = $this->saveShipment([['type' => 'Packing List', 'first_page' => 1, 'last_page' => 1]])->assertOk();
        $this->assertNotNull($response->json('warning'));
        $this->assertSame('B/L or AWB', DB::table('shipment_documents')->sole()->doc_type);
    }

    public function test_no_list_saves_one_file_as_before(): void
    {
        $this->saveShipment([])->assertOk();
        $this->assertSame('B/L or AWB', DB::table('shipment_documents')->sole()->doc_type);
    }

    private function uploadToShipment(array $fields): TestResponse
    {
        Storage::fake('local');
        DB::table('shipments')->insertOrIgnore(['shipment_id' => 1, 'reference_no' => 'AST-1', 'client_id' => '1', 'assigned_staff_id' => (string) $this->staff->user_id]);
        $path = Storage::disk('local')->path('packet-upload.pdf');
        file_put_contents($path, $this->pdf(4));

        return $this->actingAs($this->admin)->post('/shipment-management/shipment_documents_upload.php', $fields + [
            'shipment_id' => 1, 'doc_type' => 'B/L or AWB', 'file' => new UploadedFile($path, 'packet.pdf', 'application/pdf', null, true),
        ]);
    }

    public function test_upload_on_the_shipment_page_is_separated(): void
    {
        $this->needsQpdf();
        $this->uploadToShipment(['documents' => json_encode([['type' => 'Packing List', 'title' => 'PL', 'first_page' => '4', 'last_page' => '9']])])->assertStatus(422);
        $this->assertSame(0, DB::table('shipment_documents')->count());
        $this->uploadToShipment(['documents' => json_encode([
            ['type' => 'Import Entry', 'title' => 'SAD', 'first_page' => '1', 'last_page' => '3'],
            ['type' => 'Other Document', 'title' => 'Form E', 'first_page' => '4', 'last_page' => '4'],
        ])])->assertOk();
        $groups = app(\App\Services\ShipmentDocumentService::class)->groups(\App\Models\ShipmentDocument::query()->get());
        $this->assertSame(['Import Entry', 'Form E', 'Complete Packet'], $groups->keys()->all());
        foreach (DB::table('shipment_documents')->pluck('file_path') as $path) {
            Storage::disk('local')->assertExists($path);
        }
    }

    public function test_other_document_needs_a_name(): void
    {
        $this->uploadToShipment(['doc_type' => 'Other Document'])->assertStatus(422);
        $this->uploadToShipment(['doc_type' => 'Other Document', 'remarks' => 'Form E'])->assertOk();
        $this->assertSame('Other Document', DB::table('shipment_documents')->sole()->doc_type);
    }

    public function test_client_downloads_every_document_in_one_zip(): void
    {
        Storage::fake('local');
        DB::table('shipments')->insert(['shipment_id' => 1, 'reference_no' => 'AST-1', 'client_id' => '7']);
        foreach ([['B/L or AWB', 'a.pdf', 'accepted', null], ['Packing List', 'b.pdf', 'pending', null], ['Packing List', 'b.pdf', 'accepted', null], ['Packing List', 'old.pdf', 'accepted', '2026-01-01']] as $n => [$type, $name, $status, $old]) {
            Storage::disk('local')->put("uploads/AST-1/$n.pdf", "content $n");
            DB::table('shipment_documents')->insert(['shipment_id' => 1, 'doc_type' => $type, 'original_name' => $name, 'file_path' => "uploads/AST-1/$n.pdf", 'review_status' => $status, 'source' => 'client', 'superseded_at' => $old]);
        }
        DB::table('users')->insert(['full_name' => 'c', 'email' => 'c@example.com', 'role' => 'client', 'client_id' => '7', 'status' => 'active', 'password_hash' => 'x']);
        $client = User::query()->where('role', 'client')->firstOrFail();

        $response = $this->actingAs($client)->get('/shipments/1/documents/download')->assertOk()->assertDownload('AST-1_documents.zip');
        $path = $response->baseResponse->getFile()->getPathname();
        $this->assertSame('PK', substr((string) file_get_contents($path), 0, 2));
        foreach (['B_L or AWB/a.pdf' => 'content 0', 'Packing List/b.pdf' => 'content 1', 'Packing List/3_b.pdf' => 'content 2'] as $entry => $content) {
            $this->assertSame($content, file_get_contents('phar://'.$path.'/'.$entry));
        }
        $this->assertFileDoesNotExist('phar://'.$path.'/Packing List/old.pdf');

        DB::table('users')->where('user_id', $client->user_id)->update(['client_id' => '8']);
        $this->actingAs($client->fresh())->get('/shipments/1/documents/download')->assertNotFound();
    }
}
