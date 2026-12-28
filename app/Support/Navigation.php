<?php

namespace App\Support;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\Distributions\Calendar;
use Illuminate\Support\Facades\Route;

/**
 * The sidebar, grouped like the desktop menu. An item shows when the account holds its capability in at least one
 * center. Items whose page is not built yet carry the phase (M4) and show as "soon". Pattern from Micro Projects.
 */
final class Navigation
{
    public const GROUPS = [
        'main' => [
            ['key' => 'home', 'icon' => 'home', 'route' => 'home', 'capability' => null],
            // The partner's own staff only: administrators hold the capability too, but have the full pages.
            ['key' => 'partner_home', 'icon' => 'wallet', 'route' => 'partner.home', 'capability' => 'payouts.partner', 'not' => 'distributions.view'],
        ],
        'families' => [
            ['key' => 'families', 'icon' => 'home-heart', 'route' => 'families.index', 'capability' => 'families.view', 'task' => 'M4.3'],
            ['key' => 'family_map', 'icon' => 'map', 'route' => 'families.map', 'capability' => 'families.view'],
            ['key' => 'people', 'icon' => 'user', 'route' => 'people.index', 'capability' => 'people.view', 'task' => 'M4.4'],
            ['key' => 'micro_check', 'icon' => 'id', 'route' => 'micro.check', 'capability' => 'contacts.view'],
            ['key' => 'visits', 'icon' => 'calendar', 'route' => 'visits.index', 'capability' => 'visits.view'],
            ['key' => 'forms', 'icon' => 'clipboard', 'route' => 'forms.index', 'capability' => 'families.view'],
        ],
        'distributions' => [
            // In the order of the work: the money, the distribution, its lists, the day of delivery; then what they are set up from.
            ['key' => 'budgets', 'icon' => 'coins', 'route' => 'budgets.index', 'capability' => 'balances.view'],
            ['key' => 'distributions', 'icon' => 'wallet', 'route' => 'distributions.index', 'capability' => 'distributions.view'],
            ['key' => 'distribution_calendar', 'icon' => 'calendar', 'route' => 'distributions.calendar', 'capability' => 'distributions.view'],
            ['key' => 'distribution_lists', 'icon' => 'clipboard', 'route' => 'distribution-lists.index', 'capability' => 'distributions.view', 'or' => 'payouts.partner'],
            ['key' => 'scan', 'icon' => 'check', 'route' => 'scan.show', 'capability' => 'payouts.receive', 'or' => 'payouts.partner'],
            ['key' => 'partners', 'icon' => 'layers', 'route' => 'partners.index', 'capability' => 'partners.view', 'task' => 'M4.5'],
            ['key' => 'orphans', 'icon' => 'clipboard', 'route' => 'distributions.orphans', 'capability' => 'distributions.view'],
            ['key' => 'catalogue', 'icon' => 'layers', 'route' => 'distributions.catalogue', 'capability' => 'distributions.view'],
            ['key' => 'payout_scales', 'icon' => 'coins', 'route' => 'distributions.scales', 'capability' => 'distributions.view'],
            ['key' => 'finance_report', 'icon' => 'chart', 'route' => 'reports.finance', 'capability' => 'balances.view'],
            ['key' => 'balances', 'icon' => 'coins', 'route' => 'balances.index', 'capability' => 'balances.view'],
        ],
        'follow' => [
            ['key' => 'attachments', 'icon' => 'file', 'route' => 'attachments.index', 'capability' => null],
            ['key' => 'complaints', 'icon' => 'clipboard', 'route' => 'complaints.index', 'capability' => 'complaints.view', 'task' => 'M4.13'],
            ['key' => 'criteria', 'icon' => 'shield', 'route' => 'criteria.index', 'capability' => 'criteria.manage', 'task' => 'M4.13'],
            ['key' => 'reports', 'icon' => 'chart', 'route' => 'reports.index', 'capability' => 'reports.view', 'task' => 'M4.9'],
        ],
        'admin' => [
            ['key' => 'accounts', 'icon' => 'shield', 'route' => 'admin.accounts.index', 'capability' => 'accounts.manage', 'task' => 'M4.1'],
            ['key' => 'lookups', 'icon' => 'layers', 'route' => 'lookups.index', 'capability' => 'lookups.manage', 'task' => 'M4.2'],
            ['key' => 'audit', 'icon' => 'clock', 'route' => 'admin.audit', 'capability' => 'audit.view', 'task' => 'M4.11'],
        ],
        'help' => [
            ['key' => 'help', 'icon' => 'file', 'route' => 'help', 'capability' => null],
        ],
    ];

    /** @return array<string, list<array{key:string, icon:string, url:?string, badge:int, current:bool, task:?string}>> */
    public static function for(Account $account): array
    {
        $access = app(AccountAccess::class);
        $out = [];
        foreach (self::GROUPS as $group => $items) {
            foreach ($items as $item) {
                if ($item['capability'] !== null && $access->centers($account, $item['capability'])->isEmpty() && (! isset($item['or']) || $access->centers($account, $item['or'])->isEmpty())) {
                    continue;
                }
                if (isset($item['not']) && $access->centers($account, $item['not'])->isNotEmpty()) {
                    continue;
                }
                $exists = Route::has($item['route']);
                $out[$group][] = [
                    'key' => $item['key'], 'icon' => $item['icon'], 'task' => $exists ? null : ($item['task'] ?? null),
                    'url' => $exists ? route($item['route'], ['locale' => app()->getLocale()]) : null,
                    'badge' => $exists && $item['key'] === 'distribution_calendar' ? app(Calendar::class)->badge($account) : 0,
                    'current' => $exists && (request()->routeIs($item['route'].'*') || ($item['key'] === 'families' && request()->routeIs('families.active'))),
                ];
            }
        }

        return $out;
    }

    /** The phone's bottom bar: the daily pages first (distributions, not the map); the "more" button opens the sidebar. */
    private const BOTTOM = ['home', 'partner_home', 'families', 'distributions', 'distribution_lists'];

    public static function bottomBar(array $nav): array
    {
        $rank = array_flip(self::BOTTOM);

        return collect($nav)->flatten(1)->filter(fn (array $item) => $item['url'] !== null && $item['key'] !== 'family_map')
            ->sortBy(fn (array $item) => $rank[$item['key']] ?? count($rank))->take(4)->values()->all();
    }
}
