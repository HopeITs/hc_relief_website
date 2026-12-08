<?php

return [
    'title' => 'Attachments',
    'private_hint' => 'Files are private. Only staff allowed to view distributions in this center can open them.',
    'file' => 'file', 'choose' => 'Choose files', 'upload' => 'Upload', 'uploading' => 'Uploading…',
    'rules' => 'Allowed: :types. Up to :size MB per file, 10 files at a time.',
    'uploaded' => '{1} One file uploaded.|[2,*] :count files uploaded.',
    'deleted' => 'Attachment removed from the list. The file is kept in the archive.',
    'confirm_delete' => 'Remove ":name" from the attachments?',
    'name' => 'File', 'partner' => 'Partner', 'size' => 'Size', 'added' => 'Added', 'actions' => 'Actions',
    'whole_distribution' => 'Whole distribution', 'legacy' => 'Imported',
    'open' => 'Open', 'download' => 'Download', 'delete' => 'Remove',
    'empty' => 'No attachments yet', 'empty_hint' => 'Upload the signed lists or receipts as PDF or images.',
    'empty_readonly' => 'Nothing has been attached to this distribution.',
    'logo' => 'Logo', 'no_logo' => 'No logo', 'add_logo' => 'Add logo', 'replace_logo' => 'Replace logo', 'remove_logo' => 'Remove logo',
    'logo_rules' => 'PNG, JPG or WEBP, up to :size MB.',
    'logo_saved' => 'Logo saved.', 'logo_removed' => 'Logo removed.', 'confirm_remove_logo' => 'Remove this logo?',
    'errors' => [
        'too_many' => 'Upload at most 10 files at a time.',
        'required' => 'Choose a file.', 'failed' => 'The file could not be received. Try again.',
        'size' => 'The file is larger than :size MB.', 'type' => 'This file type is not allowed. Allowed: :types.',
    ],
];
