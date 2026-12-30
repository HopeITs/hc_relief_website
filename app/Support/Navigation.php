<?php

namespace App\Support;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\Distributions\Calendar;
use Illuminate\Support\Facades\DB;

/**
 * The menu (R06), in the order of the work. An item shows when the account holds its capability in at least one center.
 * 'any' => true: for every account that works in a center.
 * 'list' => false: the page is reached from the page it belongs to, so it stands on "All pages" and in the search, not in the menu.
 * 'on': the other addresses that belong to the item, so the menu still shows where the reader is.
 */
final class Navigation
{
    public const GROUPS = [
        'main' => [
            ['key' => 'home', 'icon' => 'home', 'route' => 'home', 'capability' => null],
            // The partner's own staff only: administrators hold the capability too, but have the full pages.
            ['key' => 'partner_home', 'icon' => 'wallet', 'route' => 'partner.home', 'capability' => 'payouts.partner', 'not' => 'distributions.view'],
            ['key' => 'distribution_calendar', 'icon' => 'calendar', 'route' => 'distributions.calendar', 'capability' => null, 'any' => true],
        ],
        'families' => [
            ['key' => 'families', 'icon' => 'home-heart', 'route' => 'families.index', 'capability' => 'families.view', 'on' => ['families.active', 'families.show', 'families.create', 'entry.family', 'families.edit']],
            ['key' => 'people', 'icon' => 'user', 'route' => 'people.index', 'capability' => 'people.view', 'on' => ['people.*']],
            ['key' => 'visits', 'icon' => 'calendar', 'route' => 'visits.index', 'capability' => 'visits.view', 'on' => ['visits.*', 'legacy-scores.*']],
            ['key' => 'forms', 'icon' => 'clipboard', 'route' => 'forms.index', 'capability' => 'families.view'],
            ['key' => 'complaints', 'icon' => 'mail', 'route' => 'complaints.index', 'capability' => 'complaints.view', 'on' => ['complaints.show', 'complaints.create']],
            ['key' => 'family_map', 'icon' => 'map', 'route' => 'families.map', 'capability' => 'families.view'],
            ['key' => 'micro_check', 'icon' => 'id', 'route' => 'micro.check', 'capability' => 'contacts.view'],
        ],
        'distributions' => [
            ['key' => 'distributions', 'icon' => 'wallet', 'route' => 'distributions.index', 'capability' => 'distributions.view', 'on' => ['distributions.needs']],
            ['key' => 'distribution_lists', 'icon' => 'clipboard', 'route' => 'distribution-lists.index', 'capability' => 'distributions.view', 'or' => 'payouts.partner', 'on' => ['payouts.show']],
            ['key' => 'scan', 'icon' => 'check', 'route' => 'scan.show', 'capability' => 'payouts.receive', 'or' => 'payouts.partner'],
            ['key' => 'receipts', 'icon' => 'table', 'route' => 'families.aid', 'capability' => 'distributions.view'],
            ['key' => 'partners', 'icon' => 'users', 'route' => 'partners.index', 'capability' => 'partners.view'],
            ['key' => 'orphans', 'icon' => 'warning', 'route' => 'distributions.orphans', 'capability' => 'distributions.view', 'list' => false],
            ['key' => 'balances', 'icon' => 'coins', 'route' => 'balances.index', 'capability' => 'balances.view', 'list' => false],
        ],
        'finance' => [
            ['key' => 'funders', 'icon' => 'layers', 'route' => 'funders.index', 'capability' => 'balances.view', 'or' => 'lookups.manage'],
            ['key' => 'budgets', 'icon' => 'coins', 'route' => 'budgets.index', 'capability' => 'balances.view'],
            ['key' => 'finance_report', 'icon' => 'chart', 'route' => 'reports.finance', 'capability' => 'balances.view'],
        ],
        'results' => [
            ['key' => 'reports', 'icon' => 'chart', 'route' => 'reports.index', 'capability' => 'reports.view'],
            ['key' => 'indicators', 'icon' => 'pie', 'route' => 'reports.statistics', 'capability' => 'reports.view'],
            ['key' => 'complaints_report', 'icon' => 'file', 'route' => 'complaints.report', 'capability' => 'complaints.view', 'list' => false],
            ['key' => 'team_output', 'icon' => 'users', 'route' => 'reports.index', 'query' => ['report' => 'productivity'], 'capability' => 'audit.view'],
        ],
        'admin' => [
            ['key' => 'accounts', 'icon' => 'shield', 'route' => 'admin.accounts.index', 'capability' => 'accounts.manage', 'on' => ['admin.centers.index']],
            ['key' => 'criteria', 'icon' => 'filter', 'route' => 'criteria.index', 'capability' => 'criteria.manage'],
            ['key' => 'payout_scales', 'icon' => 'coins', 'route' => 'distributions.scales', 'capability' => 'distributions.view'],
            ['key' => 'catalogue', 'icon' => 'cart', 'route' => 'distributions.catalogue', 'query' => ['tab' => 'kits'], 'capability' => 'distributions.view', 'list' => false],
            ['key' => 'lookups', 'icon' => 'settings', 'route' => 'lookups.index', 'capability' => 'lookups.manage'],
            ['key' => 'attachments', 'icon' => 'folder', 'route' => 'attachments.index', 'capability' => null],
            ['key' => 'audit', 'icon' => 'clock', 'route' => 'admin.audit', 'capability' => 'audit.view'],
        ],
        'help' => [
            ['key' => 'all_pages', 'icon' => 'table', 'route' => 'pages.index', 'capability' => null],
            ['key' => 'help', 'icon' => 'info', 'route' => 'help', 'capability' => null],
        ],
    ];

    /** @return array<string, list<array{key:string, icon:string, url:string, badge:int, current:bool, list:bool}>> */
    public static function for(Account $account): array
    {
        $access = app(AccountAccess::class);
        $holds = fn (string $capability): bool => $access->centers($account, $capability)->isNotEmpty();
        $out = [];
        foreach (self::GROUPS as $group => $items) {
            foreach ($items as $item) {
                if ($item['capability'] !== null && ! $holds($item['capability']) && ! (isset($item['or']) && $holds($item['or']))) {
                    continue;
                }
                if (($item['any'] ?? false) && $access->anyCenters($account)->isEmpty()) {
                    continue;
                }
                if (isset($item['not']) && $holds($item['not'])) {
                    continue;
                }
                $out[$group][] = [
                    'key' => $item['key'], 'icon' => $item['icon'], 'list' => $item['list'] ?? true,
                    'url' => route($item['route'], ['locale' => app()->getLocale()] + ($item['query'] ?? [])),
                    'badge' => $item['key'] === 'distribution_calendar' ? app(Calendar::class)->badge($account) : 0,
                    'current' => self::isCurrent($item),
                ];
            }
        }

        return $out;
    }

    /** Two items may open one page with a different choice on it (the team's output is a report); only one of them is "here". */
    private static function isCurrent(array $item): bool
    {
        if (! request()->routeIs($item['route'], ...($item['on'] ?? []))) {
            return false;
        }
        foreach (self::GROUPS as $items) {
            foreach ($items as $other) {
                if ($other['route'] === $item['route'] && isset($other['query'])) {
                    $chosen = collect($other['query'])->every(fn ($value, $name) => request()->query($name) === $value);
                    if (isset($item['query']) ? ! $chosen : $chosen) {
                        return false;
                    }
                }
            }
        }

        return true;
    }

    /** The phone's bottom bar: home and three pages of the account's daily work; the last button of the bar opens "All pages". */
    public static function bottomBar(array $nav): array
    {
        $items = collect($nav)->flatten(1)->keyBy('key');
        $first = match (true) {
            $items->has('partner_home') => ['partner_home', 'distribution_lists', 'scan'],
            $items->has('accounts') => ['families', 'distributions', 'reports'],
            $items->has('lookups') => ['families', 'visits', 'distributions'],
            $items->has('budgets') => ['budgets', 'distributions', 'reports'],
            default => ['families', 'visits', 'reports'],
        };

        return collect(['home', ...$first])->map(fn (string $key) => $items->get($key))->filter()->values()->all();
    }

    /** The pages the account pinned, in its order; a page it may no longer open is left out, not forgotten. @return list<string> */
    public static function pins(Account $account): array
    {
        $saved = DB::table('account_desk_layouts')->where('account_id', $account->id)->value('pinned_pages');

        return array_values(array_filter((array) json_decode((string) $saved, true), 'is_string'));
    }

    public static function togglePin(Account $account, string $key): void
    {
        abort_unless(collect(self::for($account))->flatten(1)->contains('key', $key), 403);
        DB::transaction(function () use ($account, $key): void {
            DB::table('accounts')->where('id', $account->id)->lockForUpdate()->first(['id']);
            $pins = self::pins($account);
            $pins = in_array($key, $pins, true) ? array_values(array_diff($pins, [$key])) : [...$pins, $key];
            // A row without "widgets" means the desk itself is still the default one, in the old interface too.
            DB::table('account_desk_layouts')->updateOrInsert(['account_id' => $account->id], ['pinned_pages' => json_encode($pins), 'updated_at' => now()]);
        });
    }
}
