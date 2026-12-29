<?php

return [
    'title' => 'Month review: what changed?', 'compared' => 'Compared with each partner\'s last closed list (:months).', 'not_compared' => 'No earlier closed lists to compare with, so only families that need attention are shown.',
    'progress' => ':done of :all reviewed', 'unready' => '{1} One list has no names prepared yet and is not compared.|[2,*] :count lists have no names prepared yet and are not compared.',
    'was' => 'Last time', 'is' => 'This time', 'money' => ['entered' => 'Entered', 'left' => 'Left', 'skipped' => 'Skipped', 'amount' => 'Amount changed', 'no_family' => 'Rows without a family'],
    'more' => 'More than last time by :amount.', 'less' => 'Less than last time by :amount.', 'equal' => 'The same amount as last time.', 'same' => 'Unchanged families, no need to review them: :count.',
    'kind' => 'Kind of change', 'groups' => ['entered' => 'Entered', 'left' => 'Left', 'amount' => 'Amount changed', 'attention' => 'Needs attention', 'skipped' => 'Skipped'],
    'list' => 'List', 'all_lists' => 'All lists', 'none' => 'No families here.', 'why' => 'Reason', 'state' => 'Review',
    'pick_all' => 'Select all (:count)', 'picked' => 'Selected: :count', 'mark' => 'Mark as reviewed', 'skip' => 'Skip selected', 'confirm_skip' => 'Skip the selected families in this distribution? You can put them back from "Skipped".',
    'put_back' => 'Put back', 'reviewed' => 'Reviewed', 'not_reviewed' => 'Not reviewed', 'done' => 'Marked as reviewed: :count.', 'skipped_done' => 'Skipped: :count.', 'back_done' => 'The family is back on the list.',
    'reasons' => [
        'first' => 'Its first receipt', 'returned' => 'Not on the last list. Last receipt :month', 'archived' => 'The family is archived', 'not_listed' => 'Funded but not on the list. Refresh the names',
        'other_partner' => 'Its funding moved to another partner', 'not_funded' => 'Its funding stopped', 'members' => 'Members from :from to :to', 'scale' => 'The scale changed', 'skipped' => 'Skipped for this distribution',
        'twice' => 'Two members with the same name and nearly the same age: :name', 'never_visited' => 'On the list but never visited', 'old_visit' => 'Last visit :month',
    ],
];
