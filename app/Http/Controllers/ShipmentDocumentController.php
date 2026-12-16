<?php

/*
 * FILE PURPOSE
 * File   : app/Http/Controllers/ShipmentDocumentController.php
 * Feature: Documents
 * Purpose: Upload, download (one or all as ZIP) and delete documents attached to a shipment.
 */

namespace App\Http\Controllers;

use App\Models\Shipment;
use App\Models\ShipmentDocument;
use App\Services\ActivityLogger;
use App\Services\GeminiExtractor;
use App\Services\NotificationService;
use App\Services\PdfSplitter;
use App\Services\ShipmentDocumentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use ZipArchive;

class ShipmentDocumentController extends Controller
{
    public function legacyStore(Request $request, int $shipmentId, ShipmentDocumentService $documents, ActivityLogger $activity, NotificationService $notifications): JsonResponse
    {
        $file = $request->file('file');
        $documentType = $request->input('doc_type') === ShipmentDocumentService::OTHER
            ? ShipmentDocumentService::OTHER
            : $documents->canonicalType((string) $request->input('doc_type', ''));
        $remarks = trim((string) $request->input('remarks', ''));
        if ($documentType === ShipmentDocumentService::OTHER && $remarks === '') {
            return response()->json(['ok' => false, 'error' => __('Enter a name for this document.')], 422);
        }
        if (! $documentType) {
            return response()->json(['ok' => false, 'error' => __('Choose a valid document type.')], 422);
        }
        if (mb_strlen($remarks) > 255) {
            return response()->json(['ok' => false, 'error' => __('Remarks must be 255 characters or fewer.')], 422);
        }
        if (! $file || ! $file->isValid()) {
            $message = $file && $file->getError() !== UPLOAD_ERR_OK
                ? $this->uploadError($file->getError())
                : 'Choose a file to upload.';

            return response()->json(['ok' => false, 'error' => $message], 422);
        }
        if ($file->getSize() < 1 || $file->getSize() > 10 * 1024 * 1024) {
            return response()->json(['ok' => false, 'error' => __('File is larger than 10 MB or empty.')], 422);
        }
        $extension = mb_strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, ['pdf', 'jpg', 'jpeg', 'png', 'xls', 'xlsx'], true)) {
            return response()->json(['ok' => false, 'error' => __('This file type is not supported.')], 422);
        }
        $mime = mb_strtolower((string) $file->getMimeType());
        $allowedMime = match ($extension) {
            'pdf' => ['application/pdf'],
            'jpg', 'jpeg' => ['image/jpeg'],
            'png' => ['image/png'],
            'xls' => ['application/vnd.ms-excel', 'application/msexcel', 'application/x-msexcel', 'application/x-cdf', 'application/cdfv2', 'application/octet-stream'],
            'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
        };
        if (! in_array($mime, $allowedMime, true)) {
            return response()->json(['ok' => false, 'error' => __('The file contents do not match the selected file type.')], 422);
        }

        $shipment = $this->accessibleShipment($request, $shipmentId, true);
        if ($shipment->archived_at) {
            return response()->json(['ok' => false, 'error' => __('Archived shipments are read-only.')], 409);
        }
        $hash = $documents->hashOf($file);
        if ($duplicate = $documents->duplicateOf((int) $shipment->shipment_id, $hash)) {
            return response()->json(['ok' => false, 'error' => 'Already uploaded as "'.$duplicate->doc_type.'" on '.($duplicate->uploaded_at?->format('M d, Y') ?? 'an earlier date').'. Duplicate skipped.'], 409);
        }

        if ($request->filled('documents')) {
            return $this->storeSplit($request, $file, $shipment, $hash, $documents, $activity, $notifications);
        }

        try {
            DB::transaction(function () use ($request, $file, $shipment, $documentType, $remarks, $documents, $activity, $notifications, $hash): void {
                $storedDocument = $documents->store(
                    $file,
                    (int) $shipment->shipment_id,
                    (string) $shipment->reference_no,
                    $documentType,
                    (int) $request->user()->user_id,
                    $remarks !== '' ? $remarks : null,
                    ['file_hash' => $hash],
                );
                $activity->record($request->user(), 'Shipment Document', $shipment->reference_no.' document uploaded: '.$documentType.' ('.basename($file->getClientOriginalName()).')');
                $notifications->forShipment($shipment, $request->user(), 'document', 'Document uploaded', $shipment->reference_no.': '.$documentType.' uploaded.');
            }, 3);

            return response()->json(['ok' => true, 'message' => __('Document uploaded.')])->header('Cache-Control', 'no-store');
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['ok' => false, 'error' => __('The document could not be saved. Please try again.')], 500);
        }
    }

    /** A combined PDF: keeps the original and saves each confirmed page range as its own document. */
    private function storeSplit(Request $request, UploadedFile $file, Shipment $shipment, string $hash, ShipmentDocumentService $documents, ActivityLogger $activity, NotificationService $notifications): JsonResponse
    {
        $validator = Validator::make(['documents' => json_decode((string) $request->input('documents'), true)], [
            'documents' => ['required', 'array', 'max:50'],
            'documents.*.type' => ['required', Rule::in(GeminiExtractor::SPLIT_TYPES)],
            'documents.*.title' => ['nullable', 'string', 'max:80'],
            'documents.*.first_page' => ['required', 'integer', 'min:1'],
            'documents.*.last_page' => ['required', 'integer', 'min:1', 'gte:documents.*.first_page'],
        ], ['documents.*.last_page.gte' => __('The last page cannot be before the first page.')], [
            'documents.*.first_page' => 'first page', 'documents.*.last_page' => 'last page', 'documents.*.type' => 'document type',
        ]);
        if ($validator->fails()) {
            return response()->json(['ok' => false, 'error' => $validator->errors()->first()], 422);
        }
        if ($file->getMimeType() !== 'application/pdf') {
            return response()->json(['ok' => false, 'error' => __('Only a PDF can be separated.')], 422);
        }
        $rows = $validator->validated()['documents'];
        set_time_limit(180);
        $splitter = app(PdfSplitter::class);
        $pieces = [];
        try {
            $pageCount = $splitter->pageCount($file->getRealPath());
            foreach ($rows as $row) {
                if ($row['last_page'] > $pageCount) {
                    return response()->json(['ok' => false, 'error' => 'Page '.$row['last_page'].' was entered, but the PDF has '.$pageCount.' pages.'], 422);
                }
                $pieces[] = $splitter->pages($file->getRealPath(), (int) $row['first_page'], (int) $row['last_page']);
            }
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['ok' => false, 'error' => __('The PDF could not be separated. Choose "Keep as one file" to upload it whole.')], 422);
        }

        $paths = [];
        try {
            DB::transaction(function () use ($request, $file, $shipment, $hash, $documents, $activity, $notifications, $rows, $pieces, &$paths): void {
                $userId = (int) $request->user()->user_id;
                $paths[] = $documents->store($file, (int) $shipment->shipment_id, (string) $shipment->reference_no,
                    ShipmentDocumentService::PACKET, $userId, null, ['file_hash' => $hash])->file_path;
                foreach ($rows as $index => $row) {
                    $title = trim((string) ($row['title'] ?? '')) ?: $row['type'];
                    $name = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '_', $title), '._-') ?: 'document';
                    $path = 'uploads/'.$shipment->reference_no.'/split_'.bin2hex(random_bytes(6)).'_'.$name.'.pdf';
                    if (! Storage::disk('local')->put($path, $pieces[$index])) {
                        throw new \RuntimeException(__('Could not store a split PDF.'));
                    }
                    $paths[] = $path;
                    $pages = $row['first_page'] == $row['last_page'] ? 'page '.$row['first_page'] : 'pages '.$row['first_page'].'-'.$row['last_page'];
                    ShipmentDocument::query()->create(['shipment_id' => $shipment->shipment_id, 'doc_type' => $row['type'], 'file_path' => $path,
                        'uploaded_by' => $userId, 'source' => 'staff', 'review_status' => ShipmentDocument::REVIEW_ACCEPTED,
                        'file_hash' => hash('sha256', $pieces[$index]), 'original_name' => $name.'.pdf', 'remarks' => $title.' ('.$pages.' of the packet)']);
                }
                $summary = count($rows).' documents separated from '.basename($file->getClientOriginalName());
                $activity->record($request->user(), 'Shipment Document', $shipment->reference_no.' document uploaded: '.$summary);
                $notifications->forShipment($shipment, $request->user(), 'document', 'Documents uploaded', $shipment->reference_no.': '.$summary.'.');
            });

            return response()->json(['ok' => true, 'message' => __('Documents uploaded.')])->header('Cache-Control', 'no-store');
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($paths);
            report($exception);

            return response()->json(['ok' => false, 'error' => __('The documents could not be saved. Please try again.')], 500);
        }
    }

    public function store(Request $request, int $shipmentId, ShipmentDocumentService $documents, ActivityLogger $activity, NotificationService $notifications): RedirectResponse
    {
        $data = $request->validate([
            'doc_type' => ['required', 'string', 'max:100'],
            'remarks' => ['nullable', 'string', 'max:255'],
            'file' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,xls,xlsx'],
        ]);
        $type = $documents->canonicalType($data['doc_type']);
        abort_unless($type, 422, 'Choose a valid document type.');
        $shipment = $this->accessibleShipment($request, $shipmentId, true);
        abort_if($shipment->archived_at !== null, 409, 'Archived shipments are read-only.');
        if ($duplicate = $documents->duplicateOf((int) $shipment->shipment_id, $documents->hashOf($request->file('file')))) {
            return redirect()->route('shipments.show', $shipmentId)->withErrors(['file' => __('Already uploaded as ":doc_type". Duplicate skipped.', ['doc_type' => $duplicate->doc_type])]);
        }

        $document = DB::transaction(fn () => $documents->store(
            $request->file('file'), (int) $shipment->shipment_id, (string) $shipment->reference_no,
            $type, (int) $request->user()->user_id, filled($data['remarks'] ?? null) ? trim($data['remarks']) : null
        ), 3);
        $activity->record($request->user(), 'Shipment Document', $shipment->reference_no.' document uploaded: '.$type.' ('.basename($request->file('file')->getClientOriginalName()).')');
        $notifications->forShipment($shipment, $request->user(), 'document', 'Document uploaded', $shipment->reference_no.': '.$type.' uploaded.');

        return redirect()->route('shipments.show', $shipmentId)->with('success', __('Document uploaded.'));
    }

    public function download(Request $request, int $documentId, ShipmentDocumentService $documents): BinaryFileResponse
    {
        $document = ShipmentDocument::query()->with('shipment')->findOrFail($documentId);
        $this->assertShipmentAccess($request, $document->shipment);
        abort_if($request->user()->role === 'client' && $document->superseded_at !== null, 404);
        $path = $documents->readablePath($document);
        abort_unless($path, 404, 'Document not found.');
        $name = preg_replace('/[\r\n"\\\\]/', '_', basename($path)) ?: 'shipment-document';
        $headers = ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'];
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($request->boolean('view') && in_array($extension, ['pdf', 'jpg', 'jpeg', 'png'], true)) {
            return response()->file($path, $headers + ['Content-Disposition' => 'inline; filename="'.$name.'"']);
        }

        return response()->download($path, $name, $headers);
    }

    public function downloadAll(Request $request, int $shipmentId, ShipmentDocumentService $documents): Response|BinaryFileResponse
    {
        $shipment = $this->accessibleShipment($request, $shipmentId);
        // Clients get everything listed in their Documents tab; staff get the accepted files.
        $query = $request->user()->role === 'client' ? $shipment->documents()->current() : $shipment->documents()->accepted();
        $rows = $query->orderBy('uploaded_at')->orderBy('document_id')->get()
            ->filter(fn (ShipmentDocument $document): bool => $documents->readablePath($document) !== null)->values();
        abort_if($rows->isEmpty(), 404, 'No documents are available for this shipment.');

        // One folder per document type, the same grouping as the Documents tab. Entry name => file on disk.
        $clean = fn (string $name): string => trim((string) preg_replace('/[^A-Za-z0-9._ -]+/', '_', $name), '._ -') ?: 'document';
        $files = [];
        foreach ($documents->groups($rows) as $group => $groupDocuments) {
            foreach ($groupDocuments as $document) {
                $path = (string) $documents->readablePath($document);
                $name = $clean(basename((string) ($document->original_name ?: $path)));
                $entry = $clean((string) $group).'/'.$name;
                if (isset($files[$entry])) {
                    $entry = $clean((string) $group).'/'.$document->document_id.'_'.$name;
                }
                $files[$entry] = $path;
            }
        }

        $temporary = sys_get_temp_dir().DIRECTORY_SEPARATOR.'astratrack_docs_'.bin2hex(random_bytes(12)).'.zip';
        try {
            // PharData is built into PHP, so this also works where the zip extension is off.
            $zip = class_exists(ZipArchive::class) ? new ZipArchive : new \PharData($temporary, 0, null, \Phar::ZIP);
            if ($zip instanceof ZipArchive && $zip->open($temporary, ZipArchive::CREATE) !== true) {
                throw new \RuntimeException(__('Could not open the ZIP file.'));
            }
            foreach ($files as $entry => $path) {
                $zip->addFile($path, $entry);
            }
            if ($zip instanceof ZipArchive && ! $zip->close()) {
                throw new \RuntimeException(__('Could not write the ZIP file.'));
            }
            unset($zip);
        } catch (Throwable $exception) {
            unset($zip);
            @unlink($temporary);
            report($exception);
            abort(500, __('The documents could not be packaged for download.'));
        }
        $reference = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $shipment->reference_no) ?: 'shipment';

        return response()->download($temporary, $reference.'_documents.zip', ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'])
            ->deleteFileAfterSend(true);
    }

    public function destroy(Request $request, int $documentId, ShipmentDocumentService $documents, ActivityLogger $activity, NotificationService $notifications): RedirectResponse
    {
        abort_unless($request->user()->role === 'admin', 403);
        $document = ShipmentDocument::query()->with('shipment')->findOrFail($documentId);
        $shipment = $document->shipment;
        $type = (string) $document->doc_type;
        // Archive, never delete: the row and its file stay and can be restored from Admin > Archive.
        DB::transaction(fn () => $this->archiveDocument($document, (int) $request->user()->user_id), 3);
        $activity->record($request->user(), 'Shipment Document', $shipment->reference_no.' document archived: '.$type);
        $notifications->forShipment($shipment, $request->user(), 'document', 'Document removed', $shipment->reference_no.': '.$type.' was removed.');

        return redirect()->route('shipments.show', $shipment->shipment_id)->with('success', __('Document archived. An admin can restore it from Archive.'));
    }

    public function legacyDestroy(Request $request, int $documentId, ShipmentDocumentService $documents, ActivityLogger $activity, NotificationService $notifications): JsonResponse
    {
        abort_unless($request->user()->role === 'admin', 403);
        $document = ShipmentDocument::query()->with('shipment')->find($documentId);
        if (! $document) {
            return response()->json(['ok' => false, 'error' => __('Document not found.')], 404);
        }
        $shipment = $document->shipment;
        $type = (string) $document->doc_type;

        try {
            DB::transaction(fn () => $this->archiveDocument($document, (int) $request->user()->user_id), 3);
            $activity->record($request->user(), 'Shipment Document', $shipment->reference_no.' document archived: '.$type);
            $notifications->forShipment($shipment, $request->user(), 'document', 'Document removed', $shipment->reference_no.': '.$type.' was removed.');

            return response()->json(['ok' => true, 'message' => __('Document archived.')])->header('Cache-Control', 'no-store');
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['ok' => false, 'error' => __('The document could not be deleted. Please try again.')], 500);
        }
    }

    private function archiveDocument(ShipmentDocument $document, int $userId): void
    {
        $document->forceFill(['archived_at' => now(), 'archived_by' => $userId])->save();
    }

    private function uploadError(int $error): string
    {
        return match ($error) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'File is larger than 10 MB. Compress or replace this file.',
            UPLOAD_ERR_PARTIAL => 'The upload did not finish. Replace this file and try again.',
            UPLOAD_ERR_NO_TMP_DIR => 'The server has no temporary folder for uploads.',
            UPLOAD_ERR_CANT_WRITE => 'The server could not write the file to disk.',
            UPLOAD_ERR_EXTENSION => 'A server extension stopped the upload.',
            default => 'The file could not be uploaded. Replace or remove it.',
        };
    }

    private function accessibleShipment(Request $request, int $shipmentId, bool $write = false): Shipment
    {
        $shipment = Shipment::query()->findOrFail($shipmentId);
        $this->assertShipmentAccess($request, $shipment);
        abort_if($write && $request->user()->role === 'client', 403);

        return $shipment;
    }

    private function assertShipmentAccess(Request $request, ?Shipment $shipment): void
    {
        abort_unless($shipment, 404);
        $user = $request->user();
        if ($user->role === 'client') {
            abort_unless((int) $shipment->client_id === (int) $user->client_id, 404);
        } elseif ($user->role === 'staff') {
            abort_unless((int) $shipment->assigned_staff_id === (int) $user->user_id, 404);
        } elseif ($user->role !== 'admin') {
            abort(403);
        }
    }
}
