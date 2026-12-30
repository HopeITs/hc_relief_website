<?php

namespace App\Services\SiteSave;

/**
 * What the team enters on the site and the desktop program does not know, in the order it is brought back (a table after those it points to).
 *
 * refs: column => table it points to (a table below, or one of accounts, families, people, visits, complaints).
 * keys: how a row that has no desktop number is recognised in the reloaded data; a key with an empty column does not count.
 * unique: the keys the database allows once, deleted rows included.
 * all: every row is saved, because others point to it; elsewhere only what was entered or changed on the site.
 * shared: a list common to all centers, added when missing and otherwise left as it is.
 * global: a row of no center.
 * later: columns that may point to a row of the same table further on.
 */
final class SiteTables
{
    public const TABLES = [
        'cities' => ['shared' => true, 'keys' => [['code']]],
        'programs' => ['shared' => true, 'keys' => [['code']], 'files' => ['logo_path']],
        'partner_groups' => ['shared' => true, 'keys' => [['name_ar']]],
        'item_categories' => ['shared' => true, 'keys' => [['name_ar']]],
        'attachment_categories' => ['shared' => true, 'keys' => [['code']]],
        'partners' => ['all' => true, 'refs' => ['partner_group_id' => 'partner_groups'], 'keys' => [['name_ar']], 'files' => ['logo_path']],
        'partner_programs' => ['all' => true, 'refs' => ['partner_id' => 'partners', 'program_id' => 'programs'], 'keys' => [['partner_id', 'program_id']], 'unique' => [0]],
        'payout_scales' => ['all' => true],
        'payout_scale_steps' => ['refs' => ['payout_scale_id' => 'payout_scales'], 'keys' => [['payout_scale_id', 'members_count']], 'unique' => [0]],
        'catalog_items' => ['all' => true, 'refs' => ['category_id' => 'item_categories'], 'keys' => [['name', 'unit']], 'unique' => [0]],
        'kits' => ['all' => true, 'keys' => [['name']], 'unique' => [0]],
        'kit_lines' => ['refs' => ['kit_id' => 'kits', 'catalog_item_id' => 'catalog_items'], 'keys' => [['kit_id', 'catalog_item_id']]],
        'budgets' => ['all' => true, 'refs' => ['program_id' => 'programs', 'funder_partner_id' => 'partners', 'city_id' => 'cities', 'payout_scale_id' => 'payout_scales', 'kit_id' => 'kits'],
            'keys' => [['name']], 'unique' => [0]],
        'distributions' => ['all' => true, 'refs' => ['program_id' => 'programs', 'payout_scale_id' => 'payout_scales', 'budget_id' => 'budgets', 'city_id' => 'cities'],
            'keys' => [['name']], 'unique' => [0], 'later' => ['audience_criteria']],
        'distribution_kits' => ['all' => true, 'refs' => ['distribution_id' => 'distributions', 'kit_id' => 'kits'], 'keys' => [['distribution_id', 'name']]],
        'distribution_items' => ['refs' => ['distribution_id' => 'distributions', 'distribution_kit_id' => 'distribution_kits', 'catalog_item_id' => 'catalog_items', 'category_id' => 'item_categories'],
            'keys' => [['distribution_id', 'distribution_kit_id', 'item_name', 'unit']]],
        'distribution_partners' => ['all' => true, 'refs' => ['distribution_id' => 'distributions', 'partner_program_id' => 'partner_programs'],
            'keys' => [['distribution_id', 'partner_program_id'], ['distribution_id', 'title']], 'unique' => [0]],
        'distribution_slots' => ['refs' => ['distribution_partner_id' => 'distribution_partners'], 'keys' => [['distribution_partner_id', 'slot_date', 'location']]],
        'distribution_targets' => ['refs' => ['distribution_id' => 'distributions', 'distribution_partner_id' => 'distribution_partners', 'family_id' => 'families'],
            'keys' => [['distribution_id', 'family_id']], 'unique' => [0]],
        'distribution_marks' => ['all' => true, 'refs' => ['distribution_id' => 'distributions', 'family_id' => 'families', 'distribution_partner_id' => 'distribution_partners'], 'keys' => [['distribution_id', 'family_id', 'mark']], 'unique' => [0]],
        'payout_list_items' => ['refs' => ['distribution_partner_id' => 'distribution_partners', 'family_id' => 'families'],
            'keys' => [['distribution_partner_id', 'family_id'], ['distribution_partner_id', 'manual_reason']], 'files' => ['signature_path']],
        'partner_balance_adjustments' => ['refs' => ['partner_id' => 'partners']],
        'partner_year_closings' => ['refs' => ['partner_id' => 'partners'], 'keys' => [['partner_id', 'fiscal_year']], 'unique' => [0]],
        'forms' => ['all' => true, 'keys' => [['form_key'], ['name']], 'unique' => [0, 1]],
        'form_questions' => ['all' => true, 'refs' => ['form_id' => 'forms'], 'keys' => [['form_id', 'question_key']], 'unique' => [0], 'later' => ['show_if_question_id']],
        'form_submissions' => ['refs' => ['form_id' => 'forms', 'family_id' => 'families', 'person_id' => 'people', 'distribution_id' => 'distributions'], 'keys' => [['form_id', 'source_ref']], 'unique' => [0]],
        'attachments' => ['refs' => ['family_id' => 'families', 'person_id' => 'people', 'visit_id' => 'visits', 'partner_id' => 'partners', 'program_id' => 'programs', 'distribution_id' => 'distributions',
            'distribution_partner_id' => 'distribution_partners', 'complaint_id' => 'complaints', 'category_id' => 'attachment_categories'],
            'keys' => [['distribution_id', 'original_name', 'size_bytes']], 'files' => ['file_path']],
        'calendar_reminders' => ['all' => true, 'refs' => ['account_id' => 'accounts']],
        // site: every row was made here, whoever it names. loose: a person not found again leaves the column empty, so the count of the month stays.
        'report_months' => ['all' => true, 'site' => true, 'keys' => [['month', 'version']], 'unique' => [0]],
        'report_month_people' => ['all' => true, 'site' => true, 'refs' => ['report_month_id' => 'report_months', 'person_id' => 'people', 'family_id' => 'families', 'partner_program_id' => 'partner_programs', 'city_id' => 'cities'],
            'loose' => ['person_id', 'family_id', 'partner_program_id'], 'keys' => [['report_month_id', 'person_id', 'family_id']], 'unique' => [0]],
        // Without these an account limited to a governorate or a funder would see everything after the reload.
        'account_data_scopes' => ['all' => true, 'global' => true, 'refs' => ['account_id' => 'accounts', 'city_id' => 'cities', 'program_id' => 'programs'],
            'keys' => [['account_id', 'city_id'], ['account_id', 'program_id']], 'unique' => [0, 1]],
    ];

    /** Columns that name an account. An account that did not come back leaves them empty, except where the row needs one. */
    public const ACCOUNTS = ['created_by', 'updated_by', 'received_by', 'list_approved_by', 'submitted_by', 'receipt_approved_by', 'closed_by', 'account_id'];

    public const ACCOUNT_REQUIRED = ['closed_by', 'account_id'];

    /** What a family has only on the site: the second mobile, the visit note and the code printed on its card. */
    public const FAMILY_ONLY_HERE = ['mobile_2', 'visit_suitable', 'qr_token'];

    /** What a receipt fills in: never emptied by a site row that was not received. */
    public const RECEIPT = ['is_received', 'received_at', 'received_by', 'receipt_method', 'signature_path', 'manual_reason', 'proxy_name', 'proxy_relation', 'proxy_outside'];

    /** Given by the commands of the sync day; an empty value from the site does not take it away. */
    public const KEEP_WHEN_EMPTY = ['budget_id', 'city_id'];

    /** Not compared: they say when and by whom, not what. */
    public const STAMPS = ['created_at', 'updated_at', 'created_by', 'updated_by'];
}
