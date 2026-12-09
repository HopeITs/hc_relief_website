<?php

return [
    'title' => 'Complaints', 'intro' => 'Follow family complaints by status, and record the criteria decision, assignment and follow-up.', 'search' => 'Search family code, complaint text or staff member',
    'start' => 'New complaint', 'new' => 'New complaint', 'center' => 'Center', 'family_code' => 'Family code', 'family_not_found' => 'No family has this code in the center.', 'family_file' => 'Family file', 'back' => 'Back to complaints',
    'family' => 'Family', 'received_on' => 'Received on', 'description' => 'Complaint', 'status' => 'Status', 'within_criteria' => 'Within criteria', 'priority' => 'Priority', 'assignee' => 'Assigned to', 'outcome' => 'Benefit after the complaint', 'resolved_at' => 'Closed on',
    'mine' => 'Assigned to me', 'year' => 'Year', 'all' => 'All', 'all_years' => 'All years', 'unassigned' => 'Unassigned', 'unknown_actor' => 'Not recorded',
    'statuses' => ['new' => 'New', 'under_review' => 'Under review', 'closed' => 'Closed'],
    'within' => ['not_studied' => 'Not studied yet', 'yes' => 'Yes', 'no' => 'No'],
    'suggested' => 'Suggested by the eligibility engine: :value', 'save_new' => 'Save complaint', 'save' => 'Save changes', 'cancel' => 'Cancel', 'edit' => 'Edit', 'created' => 'Complaint recorded.', 'saved' => 'Complaint saved.', 'status_changed' => 'Complaint status changed.', 'assigned' => 'Assignee updated.',
    'number' => 'Complaint #:id', 'actions' => 'Actions', 'status_note' => 'Decision note', 'status_note_hint' => 'Required when closing and when reopening.',
    'go_under_review' => 'Start review', 'go_closed' => 'Close complaint', 'go_under_review_reopen' => 'Reopen', 'go_closed_reopen' => 'Close complaint',
    'assign' => 'Assign', 'add_note' => 'New follow-up', 'add_note_button' => 'Add follow-up', 'timeline' => 'Timeline',
    'sys_created' => 'Complaint recorded', 'sys_status' => 'Status changed to “:status”', 'sys_within' => 'Criteria decision: :value', 'sys_assigned' => 'Assigned to :name', 'sys_unassigned' => 'Assignment removed',
    'error_close_note' => 'Write the decision note before closing.', 'error_close_studied' => 'Set “within criteria” (yes or no) before closing.', 'error_reopen_note' => 'Write the reason for reopening.', 'error_note' => 'Write a note of at most 2000 characters.', 'error_assignee' => 'The assignee must be an active account that can manage complaints.',
    'empty' => 'No complaints.',
    'report_title' => 'Complaints report', 'report_intro' => 'Complaint figures by year received. Every table breaks down the same total.', 'total' => 'Total', 'received_total' => 'Total (with a received date)', 'priority_open' => 'Open priority', 'benefited' => 'Ended in a benefit', 'avg_days' => 'Average days to close',
    'by_status' => 'By status', 'by_within' => 'By criteria decision', 'by_month' => 'By month', 'by_assignee' => 'By assignee', 'open' => 'Open', 'closed' => 'Closed',
];
