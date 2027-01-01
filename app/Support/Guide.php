<?php

namespace App\Support;

use App\Models\Account;
use App\Services\AccountAccess;

/** «الدليل» (/help): the desktop program beside the site. An account reads only about the work and the pages it has. The words are in lang/{ar,en}/guide.php. */
final class Guide
{
    /** Everyday work => any one of these capabilities. */
    private const TASKS = [
        'find' => ['families.view'], 'visit' => ['visits.manage'], 'distribution' => ['distributions.manage'],
        'receipt' => ['payouts.receive', 'payouts.partner'], 'complaint' => ['complaints.manage'], 'report' => ['reports.view'],
    ];

    /** What the site added, and what grew => any one of these capabilities; an empty list is for everyone. */
    private const CARDS = [
        'new' => [
            'device' => [], 'ask' => ['families.view'], 'sign' => ['payouts.receive', 'payouts.partner'], 'in_kind' => ['distributions.view'], 'calendar' => [],
            'budgets' => ['balances.view'], 'files' => ['families.view'], 'draft' => ['visits.manage'], 'forms' => ['families.view'],
        ],
        'wider' => ['family' => ['families.view'], 'complaints' => ['complaints.view'], 'stats' => ['reports.view'], 'export' => ['reports.export'], 'roles' => [], 'language' => []],
    ];

    /** Name in the desktop's own menus => [menu item of the site, query, other words people type for it]. */
    private const SCREENS = [
        'Add Family' => ['families', [], 'عائلة جديدة إدخال new'],
        'Family Marks' => ['visits', [], 'علامات تقييم أوزان score'],
        'Add Partner' => ['partners', [], 'شريك كنيسة جمعية'],
        'Add Distribution' => ['distributions', [], 'توزيعة جديدة'],
        'Distribution Schedule' => ['reports', ['report' => 'schedule'], 'مواعيد جدول العمل'],
        'Partner - Distribution' => ['distribution_lists', [], 'قائمة الصرف استلام توقيع signature'],
        'Search Families' => ['families', [], 'بحث عائلة'],
        'Search Members' => ['people', [], 'بحث فرد شخص person'],
        'Search Visits' => ['visits', [], 'بحث زيارة'],
        'Search Partners' => ['partners', [], 'بحث شريك'],
        'Search Distributions' => ['distributions', [], 'بحث توزيعة'],
        'Statistics' => ['indicators', [], 'إحصاء رسم chart'],
        'Log' => ['audit', [], 'سجل'],
        'Categories' => ['lookups', [], 'قوائم مناطق زوار lists'],
        'User' => ['accounts', [], 'مستخدم صلاحيات دور'],
        'Users Statistic' => ['team_output', [], 'إنتاجية مستخدمين'],
        'Show Map' => ['family_map', [], 'خريطة موقع'],
        'Segments Groups' => ['payout_scales', [], 'شرائح سلم'],
        'Financial' => ['finance_report', [], 'مالي'],
        'Members By Age-Gender' => ['reports', ['report' => 'age_gender'], 'عمر جنس'],
        'Distributions By Age-Gender' => ['reports', ['report' => 'distribution_age_gender'], 'عمر جنس توزيعة'],
        'Distributions Comparison' => ['reports', ['report' => 'compare'], 'مقارنة فرق'],
    ];

    /** @return array{tasks: list<string>, new: list<string>, wider: list<string>, exports: bool, backup: bool, screens: list<array{old: string, note: string, label: string, url: string, icon: string, words: string}>} */
    public static function for(Account $account): array
    {
        $access = app(AccountAccess::class);
        $may = fn (array $any): bool => $any === [] || collect($any)->contains(fn ($capability) => $access->centers($account, $capability)->isNotEmpty());
        $keep = fn (array $items): array => array_keys(array_filter($items, $may));
        $pages = collect(Navigation::for($account))->flatten(1)->keyBy('key');
        $screens = [];
        foreach (self::SCREENS as $old => [$key, $query, $words]) {
            if ($page = $pages->get($key)) {
                $screens[] = ['old' => $old, 'note' => __('guide.notes')[$old], 'label' => __('hc.nav_'.$key), 'icon' => $page['icon'], 'words' => $words,
                    'url' => $page['url'].($query === [] ? '' : '?'.http_build_query($query))];
            }
        }

        return ['tasks' => $keep(self::TASKS), 'new' => $keep(self::CARDS['new']), 'wider' => $keep(self::CARDS['wider']),
            'exports' => $may(['reports.export']), 'backup' => $may(['accounts.manage']), 'screens' => $screens];
    }
}
