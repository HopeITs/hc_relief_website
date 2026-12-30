<?php

return [
    'title' => 'Operations reports', 'intro' => 'People by age and gender, distribution comparison, work schedule, operating indicators and staff productivity. Finance reports have their own page and complaint reports live under Complaints.',
    'reports_label' => 'Reports', 'center' => 'Center', 'program' => 'Donor', 'all_programs' => 'All donors', 'partner' => 'Partner', 'all_partners' => 'All partners', 'distribution' => 'Distribution', 'choose' => 'Choose…', 'year' => 'Year', 'from' => 'From', 'to' => 'To',
    'reports' => ['age_gender' => 'People by age and gender', 'distribution_age_gender' => 'Distribution by age and gender', 'compare' => 'Distribution comparison', 'schedule' => 'Work schedule', 'indicators' => 'Operating indicators', 'productivity' => 'Staff productivity', 'received_families' => 'Families that received, by date', 'why' => 'Why did the count change?', 'months' => 'Kept months'],
    'scope' => 'Families', 'scope_all' => 'All families', 'scope_active' => 'Active families only',
    'age_range' => 'Age range', 'age_unknown' => 'No birth date', 'male' => 'Male', 'female' => 'Female', 'unspecified' => 'Unspecified', 'total' => 'Total',
    'age_note' => 'Active members of :families families. Age is the difference in calendar years (minimum 1), as in the desktop app.',
    'pick_distribution' => 'Choose a distribution', 'pick_distribution_hint' => 'This report works on the lists of one distribution.',
    'families_covered' => 'Families covered', 'kept_families' => 'Families kept', 'numbers' => 'The numbers', 'records' => 'Records entered per user',
    'previous' => 'Previous distribution', 'none' => 'None', 'compare_counts' => 'New: :new — dropped: :dropped — continuing: :kept', 'new_families' => 'New families', 'dropped_families' => 'Dropped families', 'kind' => 'Type', 'family' => 'Family', 'times_received' => 'Times received', 'received_dates' => 'Dates received', 'first_500' => 'The first 500 families are shown; the file has all of them.', 'received_note' => 'Families that received within the period. The receipt date is the day it was confirmed, or the distribution date for old rows.', 'receiver' => 'Receiver',
    'no_date' => 'No date yet', 'empty' => 'No data.', 'group' => 'Group', 'indicator' => 'Indicator', 'value' => 'Value', 'account' => 'Account',
    'indicators_note' => 'Each number is one query with a fixed definition; visit, distribution and complaint indicators use the chosen year, the rest are current.',
    'count' => 'Count', 'chart_summary' => ':group indicator comparison. Exact values are in the table below.',
    'chart_cash_note' => 'Bars compare counts. Cash delivered is shown separately in the table.',
    'groups' => ['families' => 'Families', 'people' => 'People', 'visits' => 'Visits', 'distributions' => 'Distributions', 'complaints' => 'Complaints'],
    'indicators' => [
        'families_total' => 'All families', 'families_active' => 'Active families (linked to a donor)', 'families_inactive' => 'Inactive families', 'families_shared_housing' => 'Families sharing housing', 'families_visited' => 'Families with a completed visit', 'families_never_visited' => 'Families without a completed visit', 'families_inside_criteria' => 'Families inside the criteria',
        'members_active' => 'Active members', 'members_beneficiaries' => 'Beneficiary members', 'members_male' => 'Male', 'members_female' => 'Female', 'members_children' => 'Children under 18', 'members_elderly' => 'Aged 65 and over',
        'visits_total' => 'All visits', 'visits_done' => 'Completed visits', 'visits_scheduled' => 'Scheduled visits', 'visits_cancelled' => 'Cancelled visits',
        'distributions_total' => 'Distributions', 'lists_approved' => 'Approved lists', 'families_received' => 'Families that received', 'cash_delivered' => 'Cash delivered',
        'complaints_total' => 'All complaints', 'complaints_open' => 'Open complaints', 'complaints_closed' => 'Closed complaints',
    ],
    'cols' => ['families' => 'Families added', 'people' => 'People added', 'visits' => 'Visits recorded', 'complaints' => 'Complaints recorded', 'closed' => 'Complaints closed', 'receipts' => 'Receipts confirmed', 'events' => 'Audit events'],
];
