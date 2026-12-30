<?php

return [
    'today' => 'Today', 'choose_day' => 'A date I choose', 'read_as' => 'Count as of', 'day' => 'Date', 'as_of' => 'as of :day',
    'kept_label' => ':month (kept)', 'kept_version' => ':month (kept, version :n)', 'kept' => 'kept', 'kept_months' => 'Kept months',
    'note_day' => 'Calculated now, :label: the age and status of each person as recorded by that day. A status recorded late counts from the day it was recorded. A family whose funding ended without a date is not counted as active.',
    'note_kept' => ':label: saved numbers that do not change once kept.', 'note_distribution' => 'Ages and statuses :label, the date of the distribution.',
    'families_with_people' => 'Families of these people',
    'press' => 'Press a number to see its names.', 'names' => 'Names', 'show_names' => 'Show names: :of', 'hide' => 'Hide names', 'person' => 'Person', 'sex' => 'Sex', 'birth_date' => 'Birth date', 'age' => 'Age', 'no_name' => 'Name not available',
    'first_500' => 'The first 500 of :n names are shown; the file has all of them.',
    'first' => 'From', 'second' => 'To', 'before' => 'Before', 'after' => 'After', 'difference' => 'Difference', 'age_before' => 'Age before', 'age_after' => 'Age after',
    'why_title' => 'Reasons for the change', 'why_note' => 'Those who joined minus those who left equal the difference exactly. A death or a journey counts in the month it was recorded.', 'ranges_title' => 'By age range', 'no_change' => 'Nothing changed between the two.',
    'reason_of_change' => 'Reason', 'kind' => 'Type', 'groups' => ['joined' => 'Joined the count', 'left' => 'Left the count', 'same' => 'Still counted, but changed'],
    'reasons' => [
        'born' => 'Born', 'added' => 'Added to the system or joined a family', 'returned' => 'Returned from travel or another status', 'family_in' => 'Family now matches the filter (funding or governorate)', 'corrected_in' => 'A correction added them',
        'removed' => 'Removed or left the family', 'family_out' => 'Family no longer matches the filter (funding or governorate)', 'corrected_out' => 'A correction took them out',
        'data' => 'Birth date or sex corrected', 'aged' => 'Moved from :from to :to',
    ],
    'month' => 'Month', 'version' => 'Version', 'as_of_day' => 'As of', 'people' => 'People', 'kept_on' => 'Kept on', 'kept_by' => 'Kept by', 'by_itself' => 'Automatically', 'reason' => 'Reason for correction',
    'intro' => 'Each month that ends is kept by itself the first time the site is opened in the next one, so its numbers and names stay as they were.',
    'keep_title' => 'Keep or correct a month', 'keep' => 'Keep the month', 'keep_note' => 'If the month is already kept, a new version is saved with its reason and the earlier one stays. An old month is calculated from today\'s data, so it is approximate.',
    'reason_hint' => 'Required if the month is already kept', 'open' => 'Open report', 'compare' => 'Why did it change?', 'none' => 'No months kept yet', 'done' => ':month kept, version :n.',
    'not_finished' => 'Choose a month that has ended.', 'reason_needed' => 'This month is already kept. Write the reason for the correction.',
];
