<?php

return array_merge([
    'customize' => 'Arrange cards', 'done' => 'Done', 'earlier' => 'Earlier', 'later' => 'Later', 'hide' => 'Hide', 'show' => 'Show',
    'waiting' => 'Waiting for you', 'waiting_note' => 'Oldest first: visits due and open complaints.', 'types' => ['visit' => 'Visit', 'complaint' => 'Complaint'], 'today' => 'Today', 'days' => ':count days',
    'title' => 'My desk', 'search' => 'Search',
    'cards' => ['my_complaints' => 'My open complaints', 'unassigned_complaints' => 'Complaints with no assignee', 'visits_due' => 'Visits due', 'visits_upcoming' => 'Visits this week', 'suitable_unvisited' => 'Visit-suitable families not visited', 'lists_pending' => 'Lists awaiting approval', 'receipts_month' => 'Receipts this month',
        'active_families' => 'Active families', 'new_families' => 'Families added this month', 'denied_today' => 'Refused attempts today',
        'slots_upcoming' => 'Upcoming distribution dates', 'slots_unapproved' => 'Dates with unapproved lists', 'slots_overdue' => 'Receipt approval overdue'],
    'notes' => ['my_complaints' => 'Assigned to you', 'unassigned_complaints' => 'New or under review', 'visits_upcoming' => 'Scheduled within 7 days', 'suitable_unvisited' => 'No completed visit in a year', 'visits_due' => 'Scheduled for today or earlier', 'lists_pending' => 'Distribution lists not yet approved', 'receipts_month' => 'Recorded since the start of the month',
        'active_families' => 'Linked to a donor', 'new_families' => 'Since the start of the month', 'denied_today' => 'Recorded in the event log',
        'slots_upcoming' => 'Within 7 days', 'slots_unapproved' => 'Due within 3 days', 'slots_overdue' => 'Date passed within the last 60 days'],
    'active' => ['title' => 'Active families', 'intro' => 'Families funded now, one row for each donor link, with the month it was activated and the first and last aid received.'],
    'aid' => ['all' => 'All receipts', 'title' => 'Receipts', 'intro' => 'Every receipt recorded by the center, newest first. A family appears once for each distribution it received from.'],
    'cols' => ['receiver' => 'Receiver', 'program' => 'Donor', 'partner' => 'Partner', 'activated' => 'Activated on', 'month' => 'Activation month', 'first_aid' => 'First aid', 'last_aid' => 'Last aid', 'aid_count' => 'Receipts', 'aid_total' => 'Total received',
        'aid_state' => 'Aid', 'received_on' => 'Received on', 'distribution' => 'Distribution', 'kind' => 'Type', 'members' => 'Members', 'amount' => 'Amount', 'year' => 'Year'],
    'aid_received' => 'Has received aid', 'aid_none' => 'No aid yet',
], require __DIR__.'/desk_board.php');
