<?php

/*
 * FILE PURPOSE
 * File   : app/Http/Controllers/Admin/ArchiveController.php
 * Feature: Admin - Archive
 * Purpose: Records are never permanently deleted. Anything removed (shipments, user accounts,
 *          documents) is archived; this page lists them per type and lets an admin restore them.
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Shipment;
use App\Models\ShipmentDocument;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ArchiveController extends Controller
{
    public const TABS = ['shipments' => 'Shipments', 'users' => 'User accounts', 'documents' => 'Documents'];

    public function index(Request $request): View
    {
        $tab = array_key_exists((string) $request->query('tab'), self::TABS) ? (string) $request->query('tab') : 'shipments';
        $search = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $like = '%'.addcslashes($search, '%_\\').'%';

        $counts = [
            'shipments' => Shipment::query()->whereNotNull('archived_at')->count(),
            'users' => User::query()->whereNotNull('archived_at')->count(),
            'documents' => $this->documents()->count(),
        ];

        $items = match ($tab) {
            'users' => User::query()->whereNotNull('archived_at')
                ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('full_name', 'like', $like)->orWhere('email', 'like', $like))),
            'documents' => $this->documents()->with('shipment')
                ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('doc_type', 'like', $like)->orWhere('original_name', 'like', $like)
                    ->orWhereHas('shipment', fn ($s) => $s->where('reference_no', 'like', $like)))),
            default => Shipment::query()->with('client')->whereNotNull('archived_at')
                ->when($search !== '', fn ($q) => $q->where('reference_no', 'like', $like)),
        };
        $items = $items->orderByDesc('archived_at')->paginate(20)->withQueryString();

        $archivedBy = User::query()->whereIn('user_id', collect($items->items())->pluck('archived_by')->filter()->unique())
            ->pluck('full_name', 'user_id');

        return view('admin.archive.index', ['tab' => $tab, 'tabs' => self::TABS, 'items' => $items, 'counts' => $counts, 'search' => $search, 'archivedBy' => $archivedBy]);
    }

    public function restore(Request $request, string $type, int $id, ActivityLogger $activity): RedirectResponse
    {
        $actor = $request->user();

        $label = DB::transaction(function () use ($type, $id): string {
            $record = match ($type) {
                'users' => User::query()->lockForUpdate()->findOrFail($id),
                'documents' => $this->documents()->with('shipment')->lockForUpdate()->findOrFail($id),
                default => Shipment::query()->lockForUpdate()->findOrFail($id),
            };
            abort_if($record->archived_at === null, 409, 'This record is not archived.');
            $record->forceFill(['archived_at' => null, 'archived_by' => null, 'archive_reason' => null])->save();

            return match ($type) {
                // Restored accounts stay inactive until an admin activates them in User Management.
                'users' => 'Account '.$record->full_name,
                'documents' => ($record->shipment?->reference_no ?? 'Shipment').' document '.$record->doc_type,
                default => 'Shipment '.$record->reference_no,
            };
        }, 3);

        $activity->record($actor, $type === 'users' ? 'Account Update' : ($type === 'documents' ? 'Shipment Document' : 'Shipment Update'), $label.' restored from archive');
        $note = $type === 'users' ? ' It is still inactive; activate it in User Management.' : '';

        return redirect()->route('admin.archive', ['tab' => $type])->with('success', $label.' was restored.'.$note);
    }

    private function documents()
    {
        return ShipmentDocument::query()->withoutGlobalScope(ShipmentDocument::ARCHIVE_SCOPE)->whereNotNull('archived_at');
    }
}
