<?php

/*
 * Owner-approved 2026-12-08 (v5).
 * One attachments table for every record that can carry paper documents, replacing distribution_attachments.
 * Each file belongs to exactly one record: one owner column is set (distribution_partner_id only together with
 * distribution_id). The attachment service enforces that rule and tests cover it; the schema format has no CHECK.
 * Electronic signatures stay in payout_list_items.signature_path (T18); logos stay in logo_path.
 */
$schema = require __DIR__.'/unified-schema-v4.php';
$schema['meta']['version'] = 'f2f-unified-v5';
$schema['groups']['attachments'] = 'المرفقات';

// distribution_attachments never held source data (new in v2); its role moves to attachments.
unset($schema['tables']['distribution_attachments']);

$schema['tables']['attachment_categories'] = ['group' => 'attachments', 'scope' => 'lookup', 'columns' => [
    // name_ar, name_en, sort_order and is_active come with the lookup scope.
    'code' => 'str:40|unique|new|ar:الرمز',
    'applies_to' => 'json|null|new|ar:يظهر في',
], 'note' => 'editable list of document kinds (signed list, approval, donor document, item list, identity, medical, financial, complaint document, other). applies_to lists the owner kinds a category is offered for; null = all'];

$schema['tables']['attachments'] = ['group' => 'attachments', 'scope' => 'center',
    'indexes' => [['category_id']], 'columns' => [
        'family_id' => 'fk:families|null|new|ar:العائلة',
        'person_id' => 'fk:people|null|new|ar:الفرد',
        'visit_id' => 'fk:visits|null|new|ar:الزيارة',
        'partner_id' => 'fk:partners|null|new|ar:الجهة',
        'program_id' => 'fk:programs|null|new|ar:البرنامج / الممول',
        'distribution_id' => 'fk:distributions|null|new|ar:التوزيع',
        'distribution_partner_id' => 'fk:distribution_partners|null|new|ar:جهة التوزيع',
        'complaint_id' => 'fk:complaints|null|new|ar:الشكوى',
        'category_id' => 'fk:attachment_categories|null|new|ar:التصنيف',
        'title' => 'str:150|null|new|ar:العنوان',
        'note' => 'text|null|new|ar:ملاحظة',
        'document_date' => 'date|null|new|ar:تاريخ الوثيقة',
        'file_path' => 'str:255|new',
        'original_name' => 'str:255|new|ar:اسم الملف',
        'mime_type' => 'str:100|new',
        'size_bytes' => 'int|new',
    ], 'note' => 'paper documents for one record each: family, person, visit, partner, program (donor), distribution (optionally one of its partners: signed paper lists) or complaint. Private disk, soft delete keeps the file. Replaces distribution_attachments'];

return $schema;
