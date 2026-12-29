<?php

return [
    'comma' => ', ',
    'new_hint' => 'The code is enough, with or without the city letter.', 'next' => 'Continue',
    'family_not_found' => 'No family has this code.', 'title' => 'Visits', 'intro' => 'Every scheduled, completed and cancelled visit, with search, filters and export.', 'search' => 'Search by family code, visit name or cancel reason',
    'visit' => 'Visit', 'create' => 'New visit', 'add' => 'Add visit', 'edit' => 'Edit visit', 'save' => 'Save visit', 'cancel' => 'Cancel', 'open' => 'Open visit',
    'saved' => 'Visit saved.', 'deleted' => 'Visit deleted. Its data stays in the records.', 'delete' => 'Delete visit',
    'delete_confirm' => 'Delete this visit? It leaves the lists and its data is kept.', 'details' => 'Visit details', 'results' => 'Visit results',
    'results_hint' => 'Visit team, links and story. Usually filled in once the visit is done.', 'back_family' => 'Back to the family file', 'center' => 'Center', 'year' => 'Year',
    'none' => 'Not set', 'inactive' => 'inactive', 'name_hint' => 'Leave empty to use the visit type name.',
    'fields' => [
        'family' => 'Family code', 'visit_type_id' => 'Visit type', 'name' => 'Visit name', 'me_round' => 'M&E round', 'state' => 'Visit status',
        'scheduled_on' => 'Scheduled date', 'scheduled_time' => 'Time', 'visited_on' => 'Visit date', 'cancel_reason' => 'Cancel reason',
        'team' => 'Visit team', 'visitor' => 'Volunteer', 'visitor_1' => 'Data entry 1', 'visitor_2' => 'Data entry 2', 'other_visitors' => 'Other visitors',
        'links' => 'Links', 'link' => 'Link :n', 'story' => 'Story', 'copied_from' => 'Answers copied from',
    ],
    'states' => ['scheduled' => 'Scheduled', 'done' => 'Done', 'cancelled' => 'Cancelled', 'cancelled_final' => 'Cancelled for good'],
    'errors' => [
        'type' => 'Choose an active visit type.', 'state' => 'Choose the visit status.', 'date' => 'Enter a valid date.', 'time' => 'Write the time as 14:30.',
        'scheduled_required' => 'The scheduled date cannot be empty.', 'no_visit_date' => 'Only a visit that is done has a visit date.',
        'reason_required' => 'Enter the cancel reason.', 'visit_date_required' => 'Enter the visit date.',
        'before_schedule' => 'The visit date cannot be before the scheduled date.', 'future_visit' => 'The visit date cannot be in the future.',
        'round' => 'Choose an M&E round.', 'round_taken' => 'This family already has an M&E visit in this round.', 'visitor' => 'Choose a volunteer from the list.',
        'same_visitor' => 'Choose a volunteer other than data entry 1.', 'link' => 'Write a full link starting with https://',
    ],
];
