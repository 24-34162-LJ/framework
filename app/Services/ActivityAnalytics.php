<?php

/*
 * FILE PURPOSE
 * File   : app/Services/ActivityAnalytics.php
 * Feature: Reports - Activity
 * Purpose: The audit view of the activity log: who did what and when. Separates sign-ins from work,
 *          flags sensitive actions (money, corrections, approvals, account and access changes),
 *          shows work outside office hours, activity per user, and users whose sensitive actions
 *          jumped compared with the previous period.
 *
 * Definitions:
 *  - Sign-in : User Account entries whose details action is login or logout.
 *  - Sensitive: see isSensitive(). Bill creation is routine; payments, corrections, approvals,
 *               rejections, account activation/archiving, roles and passwords are sensitive.
 *  - After hours: before 08:00, from 18:00, or on a Saturday or Sunday (local time).
 *  - Unusual : at least 5 sensitive actions and more than double the previous period.
 */

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ActivityAnalytics
{
    public const OFFICE_START = 8;

    public const OFFICE_END = 18;

    private const SENSITIVE_TYPES = ['Transaction Change', 'Account Update'];

    private const SENSITIVE_WORDS = '/correct|reject|approv|verif|deactivat|activated|archiv|restor|delet|role|password|payment|refund|discount|void|cancel/i';

    public static function isSensitive(string $type, string $description): bool
    {
        if (in_array($type, self::SENSITIVE_TYPES, true)) {
            return true;
        }
        if ($type === 'Billing Change') {
            return ! preg_match('/^Bill \S+ created|evidence recorded/i', $description);
        }
        if ($type === 'ID Verification' && preg_match('/^Viewed|check started/i', $description)) {
            return false;
        }

        return (bool) preg_match(self::SENSITIVE_WORDS, $description);
    }

    public function summary(string $from, string $to): array
    {
        $start = CarbonImmutable::parse($from)->toDateString();
        $end = CarbonImmutable::parse($to)->toDateString();
        $days = CarbonImmutable::parse($start)->diffInDays(CarbonImmutable::parse($end)) + 1;
        $prevEnd = CarbonImmutable::parse($start)->subDay()->toDateString();
        $prevStart = CarbonImmutable::parse($prevEnd)->subDays($days - 1)->toDateString();

        $now = $this->entries($start, $end);
        $prev = $this->entries($prevStart, $prevEnd);
        $kpis = fn (Collection $rows) => [
            'total' => $rows->count(),
            'work' => $rows->where('signin', false)->count(),
            'sensitive' => $rows->where('sensitive', true)->count(),
            'users' => $rows->where('signin', false)->pluck('actor_key')->unique()->count(),
            'signins' => $rows->where('kind', 'login')->count(),
            'after_hours' => $rows->where('signin', false)->where('after_hours', true)->count(),
        ];
        $k = $kpis($now);
        $kp = $kpis($prev);

        // Per day: everyday work, sensitive, sign-ins
        $daily = [];
        for ($d = CarbonImmutable::parse($start); $d->toDateString() <= $end; $d = $d->addDay()) {
            $daily[$d->toDateString()] = ['day' => $d->toDateString(), 'work' => 0, 'sensitive' => 0, 'signins' => 0];
        }
        foreach ($now as $e) {
            $daily[$e->day][$e->signin ? 'signins' : ($e->sensitive ? 'sensitive' : 'work')]++;
        }

        $hours = array_fill(0, 24, 0);
        $weekdays = array_fill_keys(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'], 0);
        foreach ($now->where('signin', false) as $e) {
            $hours[$e->hour]++;
            $weekdays[$e->weekday]++;
        }

        $prevSensitive = $prev->where('sensitive', true)->countBy('actor_key');
        $users = $now->groupBy('actor_key')->map(function (Collection $rows) use ($prevSensitive) {
            $first = $rows->first();
            $work = $rows->where('signin', false);
            $sensitive = $rows->where('sensitive', true)->count();

            return [
                'user' => $first->actor,
                'role' => $first->actor_role,
                'actions' => $work->count(),
                'sensitive' => $sensitive,
                'sensitive_prev' => (int) ($prevSensitive[$first->actor_key] ?? 0),
                'after_hours' => $work->where('after_hours', true)->count(),
                'signins' => $rows->where('kind', 'login')->count(),
                'last_seen' => $rows->max('created_at'),
            ];
        })->sortByDesc('actions')->values();

        $unusual = $users->filter(fn ($u) => $u['sensitive'] >= 5 && $u['sensitive'] > 2 * $u['sensitive_prev'])->sortByDesc('sensitive')->values();

        return [
            'period' => ['from' => $start, 'to' => $end, 'prev_from' => $prevStart, 'prev_to' => $prevEnd],
            'kpis' => $k + ['prev' => $kp, 'unusual' => $unusual->count()],
            'daily' => array_values($daily),
            'hours' => $hours,
            'weekdays' => $weekdays,
            'by_type' => $now->where('signin', false)->countBy('activity_type')->sortDesc()->all(),
            'users' => $users->all(),
            'unusual' => $unusual->all(),
            'sensitive_list' => $now->where('sensitive', true)->sortByDesc('created_at')->values()->all(),
            'after_hours_list' => $now->where('signin', false)->where('after_hours', true)->sortByDesc('created_at')->values()->all(),
        ];
    }

    private function entries(string $start, string $end): Collection
    {
        return DB::table('activity_log as a')->leftJoin('users as u', 'u.user_id', '=', 'a.performed_by')
            ->whereDate('a.created_at', '>=', $start)->whereDate('a.created_at', '<=', $end)
            ->get(['a.activity_id', 'a.activity_type', 'a.description', 'a.details_json', 'a.performed_by', 'a.created_at',
                DB::raw("COALESCE(a.performed_by_name, u.full_name, 'System') AS actor"), DB::raw("COALESCE(a.performed_by_role, u.role, 'system') AS actor_role")])
            ->each(function ($e): void {
                $at = CarbonImmutable::parse($e->created_at);
                $action = (json_decode((string) $e->details_json, true) ?: [])['action'] ?? null;
                $e->kind = in_array($action, ['login', 'logout'], true) ? $action : 'work';
                $e->signin = $e->kind !== 'work';
                $e->sensitive = ! $e->signin && self::isSensitive((string) $e->activity_type, (string) $e->description);
                $e->day = $at->toDateString();
                $e->hour = (int) $at->format('G');
                $e->weekday = $at->format('D');
                $e->after_hours = $at->isWeekend() || $e->hour < self::OFFICE_START || $e->hour >= self::OFFICE_END;
                $e->actor_key = $e->performed_by ? 'u'.$e->performed_by : 'n'.$e->actor;
                unset($e->details_json);
            });
    }
}
