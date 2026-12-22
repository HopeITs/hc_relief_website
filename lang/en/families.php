<?php

return [
    'coordinates_pair' => 'Enter latitude and longitude together, or clear both.',
    'text_too_long' => 'The text exceeds the available storage size. Please shorten it.',
    'remove_links_first' => 'Remove the shared housing links before turning this option off.',
    'self_cohabitation' => 'A family cannot share housing with itself.',
    'flags' => ['evaluation' => 'Under evaluation', 'approval' => 'Approved', 'pdm' => 'PDM', 'pvm' => 'PVM'],
    'fields' => [
        'code' => 'Family code', 'booklet_number' => 'Family booklet number', 'denomination_id' => 'Denomination',
        'city_id' => 'City', 'visit_suitable' => 'Suitable for a visit', 'area_id' => 'Area', 'address' => 'Address', 'building_no' => 'Building number', 'floor' => 'Floor',
        'latitude' => 'Latitude', 'longitude' => 'Longitude', 'landline' => 'Landline', 'mobile' => 'Mobile', 'mobile_2' => 'Second mobile',
        'lives_with_other_family' => 'Lives with another family', 'notes' => 'Notes', 'partner_notes' => 'Partner notes',
        'flag' => 'Flag', 'is_on' => 'Enabled', 'note' => 'Note', 'other_family_id' => 'Other family',
    ],
    'validation' => [
        'required' => 'The :attribute field is required.', 'string' => 'The :attribute must be text.',
        'integer' => 'The :attribute must be a whole number.', 'numeric' => 'The :attribute must be a number.',
        'boolean' => 'Choose yes or no for :attribute.', 'exists' => 'Choose an available :attribute in this center.',
        'unique' => 'This family code is already used in this center, including archived records.',
        'max.string' => 'The :attribute must not exceed :max characters.',
        'between.numeric' => 'The :attribute must be between :min and :max.',
        'decimal' => 'The :attribute accepts up to six decimal places.', 'in' => 'Choose a valid :attribute.',
    ],
];
