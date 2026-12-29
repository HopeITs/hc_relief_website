<?php

return [
    'title' => 'Forms', 'intro' => 'The forms filled for families: relief, medical, coupon and others. The answers show in the family file.',
    'new' => 'New form', 'edit' => 'Edit', 'open' => 'View', 'copy' => 'Copy', 'copy_name' => ':name (copy)', 'back' => 'Back to forms', 'center' => 'Center',
    'name' => 'Form name', 'kind' => 'Type', 'target' => 'Filled for', 'description' => 'Short description', 'active' => 'Active', 'inactive' => 'Off', 'status' => 'Status', 'actions' => 'Actions',
    'kinds' => ['relief' => 'Relief', 'medical' => 'Medical', 'coupon' => 'Coupon', 'other' => 'Other'],
    'targets' => ['family' => 'The family', 'person' => 'One family member'],
    'questions' => 'Questions', 'question' => 'Question', 'question_n' => 'Question :n', 'add_question' => 'Add question', 'remove' => 'Delete question', 'up' => 'Move up', 'down' => 'Move down',
    'remove_confirm' => 'Delete this question from the form? Earlier answers to it stay in the family files.',
    'type' => 'Answer type', 'types' => ['text' => 'Short text', 'long_text' => 'Long text', 'number' => 'Number', 'date' => 'Date', 'yes_no' => 'Yes or no', 'single' => 'One choice', 'multiple' => 'Several choices'],
    'options' => 'Choices', 'options_hint' => 'One choice per line.', 'hint' => 'Help for the question', 'required' => 'Required',
    'show_if' => 'Show the question', 'show_always' => 'Always', 'show_after' => 'After: :label', 'show_if_value' => 'When the answer is',
    'filled' => 'Filled forms', 'save' => 'Save', 'cancel' => 'Cancel', 'delete' => 'Delete form', 'delete_confirm' => 'Delete this form?',
    'saved' => 'Form saved.', 'deleted' => 'Form deleted.', 'empty' => 'No forms yet', 'empty_hint' => 'Create a form and add its questions, then fill it from the family file.',
    // In the family file
    'family_intro' => 'Every form filled for this family.', 'choose_form' => 'Choose the form', 'fill' => 'Fill a form', 'none' => 'No forms for this family yet', 'none_hint' => 'Choose a form to fill.',
    'filled_on' => 'Filled on', 'filled_by' => 'Filled by', 'person' => 'Person', 'distribution' => 'Linked distribution', 'no_distribution' => 'Not linked', 'choose' => 'Choose…', 'no_answer' => 'No answer',
    'answers_saved' => 'Answers saved.', 'answers_deleted' => 'The form was deleted from the family file.', 'answers_delete' => 'Delete', 'answers_delete_confirm' => 'Delete this form from the family file?', 'answer' => 'Answer',
    'errors' => [
        'name' => 'The form name is required, up to 100 characters.', 'duplicate' => 'A form with this name exists.', 'description' => 'The description is over 500 characters.', 'choose' => 'Choose from the list.',
        'target_fixed' => 'Who the form is about cannot change once it has been filled.', 'type_fixed' => 'The answer type cannot change because the question has answers. Add a new question.',
        'no_questions' => 'Add at least one question.', 'too_many' => 'At most :max questions.', 'label' => 'The question is required, up to 200 characters.', 'hint' => 'The help text is over 300 characters.',
        'options' => 'Write at least two choices and at most :max, up to 150 characters each.', 'show_if' => 'The question it depends on must come before it.', 'show_if_value' => 'Choose the answer that shows the question.',
        'filled' => 'This form has been filled for families, so it cannot be deleted. Turn it off instead.',
        'filled_on' => 'Enter a valid date, not after today.', 'filled_by' => 'The name is over 100 characters.', 'person' => 'Choose a family member.', 'distribution' => 'The family is not on a list of this distribution.',
        'required' => 'This question is required.', 'too_long' => 'The answer is too long.', 'number' => 'Enter a number, with at most two decimals.', 'date' => 'Enter a valid date.', 'empty' => 'Answer at least one question.',
    ],
    'none_person' => 'No forms for this person yet', 'person_intro' => 'Every form filled about this person.',
];
