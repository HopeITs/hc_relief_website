<?php

/** "My desk" page: widget titles, descriptions and page texts. Merged into desk.* from desk.php. */
return [
    'hello_morning' => 'Good morning, :name', 'hello_evening' => 'Good evening, :name',
    'sentence_overdue' => 'You have overdue tasks (:n)', 'sentence_today' => 'and tasks for today (:n).', 'sentence_today_only' => 'You have tasks for today (:n).', 'sentence_week' => 'Your tasks this week (:n).',
    'sentence_clear' => 'Nothing is waiting for you. A quiet day.', 'sentence_partner' => 'You have :n payout lists for your partner.',
    'new_family' => 'Family', 'search' => 'Search',
    'edit_hint' => 'Pick what matters to you from the whole program and put it in your order. No data changes.', 'add_widget' => 'Add to my desk', 'add' => 'Add', 'remove' => 'Remove', 'reset' => 'Restore the default layout',
    'reset_confirm' => 'The page goes back to the default layout for your role. Continue?', 'empty_title' => 'Your desk is empty', 'find' => 'Search widgets', 'all_added' => 'You have added everything available to you.',
    'shortcut_note' => 'Shortcut to the page',
    'group_work' => 'Work', 'group_families' => 'Families', 'group_visits' => 'Visits', 'group_complaints' => 'Complaints', 'group_distributions' => 'Distributions and partners', 'group_admin' => 'Administration and monitoring', 'group_shortcuts' => 'Shortcuts to program pages',
    'filter' => 'Filter tasks', 'bucket_all' => 'All', 'bucket_overdue' => 'Overdue', 'bucket_today' => 'Today', 'bucket_week' => 'This week',
    'type_all' => 'All types', 'type_visit' => 'Visits', 'type_complaint' => 'Complaints', 'type_approval' => 'Approvals', 'type_slot' => 'Appointments',
    'show_all' => 'Show all tasks (:n)', 'show_less' => 'Show less', 'open' => 'Open', 'of' => 'of', 'received_progress' => 'Receipt progress',
    'tasks_clear' => 'All done', 'tasks_clear_note' => 'No visits, complaints or approvals are waiting for you.', 'attention_clear' => 'Nothing needs your attention', 'stage_none' => 'No distributions yet.',
    'activity_none' => 'No activity recorded.', 'partner_none' => 'No lists for your partner right now.', 'next_slot' => 'Next appointment', 'receive_now' => 'Open receiving mode',
    'vs_prev' => 'Last month :n', 'all_closed' => 'All closed',
    'kind_approve_list' => 'List to approve', 'kind_close_receipt' => 'Close the receipt', 'kind_visit_due' => 'Visit due', 'kind_visit_soon' => 'Visit coming up',
    'kind_complaint_mine' => 'Complaint assigned to you', 'kind_complaint_unassigned' => 'Complaint with no assignee', 'kind_slot_overdue' => 'Receipt approval overdue', 'kind_slot_unapproved' => 'Appointment, list not approved', 'kind_slot_soon' => 'Distribution appointment',
    'action_review' => 'Review', 'action_close' => 'Close', 'action_visit' => 'Record visit', 'action_assign' => 'Assign', 'action_open' => 'Open',
    'attn_orphan_payouts' => 'Payouts without a family', 'attn_slots_overdue' => 'Receipt approval overdue', 'attn_slots_unapproved' => 'Near appointments, lists not approved', 'attn_unassigned_complaints' => 'Complaints with no assignee', 'attn_denied_today' => 'Refused attempts today',
    'w' => [
        'tasks' => 'My tasks', 'stage' => 'Current distribution', 'attention' => 'Needs attention', 'week' => 'The week ahead', 'activity' => 'Latest activity', 'partner_lists' => 'My partner lists',
        'suitable_unvisited' => 'Visit-suitable families not visited', 'visits_due' => 'Visits due', 'visits_week' => 'Visits this week', 'visits_month' => 'Visits this month', 'my_complaints' => 'My open complaints', 'unassigned_complaints' => 'Complaints with no assignee', 'open_complaints' => 'Open complaints',
        'active_families' => 'Active families', 'new_families' => 'New families this month', 'families_total' => 'All families', 'people_total' => 'People',
        'lists_pending' => 'Lists awaiting approval', 'receipts_month' => 'Receipts this month', 'slots_upcoming' => 'Upcoming distribution dates', 'slots_unapproved' => 'Dates with unapproved lists', 'slots_overdue' => 'Receipt approval overdue',
        'orphan_payouts' => 'Payouts without a family', 'distributions_year' => 'Distributions this year', 'denied_today' => 'Refused attempts today',
    ],
    'wd' => [
        'tasks' => 'Visits, complaints, approvals and appointments, most urgent first.', 'stage' => 'Where the distribution stands and how much is received.', 'attention' => 'Things that look missing or late, each with a page to fix it.', 'week' => 'Distribution appointments in the next seven days.',
        'activity' => 'The latest entries of the event log.', 'partner_lists' => 'The payout lists of your partner and their receipt progress.',
        'suitable_unvisited' => 'No completed visit in a year', 'visits_due' => 'Scheduled for today or earlier', 'visits_week' => 'Scheduled within 7 days', 'visits_month' => 'Completed since the start of the month', 'my_complaints' => 'Assigned to you', 'unassigned_complaints' => 'New or under review', 'open_complaints' => 'New or under review',
        'active_families' => 'Linked to a program', 'new_families' => 'Since the start of the month', 'families_total' => 'All registered', 'people_total' => 'All registered',
        'lists_pending' => 'Payout lists not yet approved', 'receipts_month' => 'Recorded since the start of the month', 'slots_upcoming' => 'Within 7 days', 'slots_unapproved' => 'Within 3 days', 'slots_overdue' => 'Date passed within the last 60 days',
        'orphan_payouts' => 'Payout rows waiting for a family code', 'distributions_year' => 'Since the start of the year', 'denied_today' => 'Recorded in the event log',
    ],
];
