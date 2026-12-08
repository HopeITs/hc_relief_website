<?php

/*
 * F2F unified schema v2 — design definition (M1, 8 December 2026). v2 applies the owner answers to the v1 review:
 * scoring is no longer used (desktop marks and weights become a read-only archive), food level leaves the form
 * but stays in old visits, -1 in visit answers means N/A (not answered).
 *
 * Built by build-schema.php into unified-schema-v2.json (with SHA-256), visit-question-catalog.md and
 * m1-schema-review.html. After approval this file drives the M2 migrations and the M3 transfer tool.
 *
 * Scopes (standard columns added by the builder):
 *   center        id, center_id, legacy_id, ..., created_by, updated_by, created_at, updated_at, deleted_at
 *                 UNIQUE(center_id, legacy_id)
 *   center_detail like center, plus legacy_table and legacy_group, for rows unpivoted from wide legacy
 *                 tables (one legacy row -> many rows). UNIQUE(center_id, legacy_table, legacy_id, legacy_group)
 *   lookup        id, name_ar, name_en, ..., sort_order, is_active, created_at, updated_at
 *                 (legacy ids resolve through lookup_legacy_map; the N/A row id=0 becomes NULL)
 *   center_lookup lookup + center_id (values that belong to one center: areas, visitors)
 *   global        id, ..., created_at, updated_at
 *
 * Column syntax: 'type|flag|flag'.
 *   Types: str:N, text, longtext, int, bigint, smallint, tinyint, bool, date, datetime, dec:P,S,
 *          enum:a,b,c, json, char:N, fk:<table>.
 *   Flags: null, unique, index, src:<column> or src:<table>.<column>, tx:<transform>,
 *          ar:<Arabic label>, retired (kept read-only, not asked in new visits), new (no legacy source),
 *          gen:<SQL expression> (stored generated column).
 *
 * Transforms (exact rules in transfer-mapping.md):
 *   trim, int, date, money (float/int -> DECIMAL(15,2), any rounding > 0.005 recorded), rate (-> DECIMAL(14,4)),
 *   lookup (legacy id -> lookup_legacy_map; 0 -> NULL), bool01 (0/1 -> bool; else NULL + exception),
 *   yesno (desktop answers: 0 -> false, any positive number -> true (the desktop stores "yes" as 1, as the question
 *   number, or as another code: aid_1 = 8, haschronic_medicine = 9), -1 (N/A, owner 2026-12-08) / blank -> NULL; other values recorded),
 *   sex, food_level, savings, car_usage, frequency, visit_state, me_round, role, hash, file, year,
 *   account_by_name, payout_amount, program_from_partners, first_received, score_snapshot, complaint, pair.
 */

return [
    'meta' => [
        'version' => 'f2f-unified-v2',
        'database' => 'one MySQL 8.4 database, utf8mb4_unicode_ci (legacy is utf8mb4_bin)',
        'centers' => [
            ['code' => 'ALP', 'name_ar' => 'حلب', 'name_en' => 'Aleppo', 'legacy_database' => 'hcsyria_f2f_ajudy', 'notes' => 'J&M (hcsyria_f2f_jesus_mary) is not used and is not imported'],
        ],
        'source_dump' => 'hcsyria_f2f_ajudy202612081403.sql (Percona 8.4.11, 2026-12-08), 102 tables, 17 procedures, 10 triggers',
        'ids' => 'every table uses BIGINT id; the legacy id stays in legacy_id; family code stays as typed and is unique per center',
        'deletes' => 'business rows are soft-deleted (deleted_at) and audited; hard delete only by administrators',
        'retired_fields' => 'fields the owner removed from the visit questionnaire (2026-12-08) are imported in full, shown read-only in old visits, and not asked in new visits',
        'programs' => 'legacy table donor holds the program codes (F2F, MPC) with the funder in name_en, so it becomes programs. A family can be enrolled in several programs over time but active in one only (active_guard)',
        'rollover' => 'per partner and fiscal year (Jan-Dec): balance = received from partner - admin cost - paid to families (received rows). At year close the user keeps the balance in the closed year or carries all or part to the new year (partner_year_closings)',
        'scoring' => 'the new system has no family scoring (owner 2026-12-08). The desktop marks (tmarks) and the weights they used are imported as a read-only archive and shown on the old visits only',
        'payouts' => 'payout amount is frozen when the list is approved; imported rows get the amount the desktop shows today (payout_amount transform)',
        'business_rules_from_triggers' => [
            'beneficiaries_count = people of the family whose current status is an active state (legacy personstate ids 0,1,6,8 = type Active)',
            'every change of members or statuses writes a family_member_count_snapshots row (one per day, updated on the same day)',
            'moving or removing a member closes the member current status in the old family',
            'family lives_with_other_family follows family_cohabitations',
            'person has_microproject follows person_microproject_records',
        ],
    ],

    'groups' => [
        'core' => 'المراكز والبرامج والحسابات والصلاحيات',
        'lookups' => 'القوائم',
        'families' => 'العائلات',
        'people' => 'الأفراد',
        'visits' => 'الزيارات واستبيان الزيارة',
        'distributions' => 'الجهات والتوزيعات وقوائم التوقيع والأرصدة',
        'scoring' => 'المعايير وأرشيف التقييم (قراءة فقط)',
        'complaints' => 'الشكاوى',
        'audit' => 'التدقيق والنقل',
    ],

    'tables' => [
        // ---------------------------------------------------------------- core
        'centers' => ['group' => 'core', 'scope' => 'global', 'columns' => [
            'code' => 'str:10|unique', 'name_ar' => 'str:100', 'name_en' => 'str:100', 'legacy_database' => 'str:64|null', 'is_active' => 'bool',
        ]],
        'programs' => ['group' => 'core', 'scope' => 'global', 'source' => 'donor', 'legacy_key' => 'lookup_legacy_map', 'columns' => [
            'code' => 'str:20|unique|src:name|tx:trim|ar:رمز البرنامج',
            'name_ar' => 'str:150|ar:اسم البرنامج',
            'name_en' => 'str:150|null',
            'funder_name' => 'str:150|null|src:name_en|tx:trim|ar:الجهة الممولة',
            'logo_path' => 'str:255|null|new|ar:الشعار',
            'sort_order' => 'int', 'is_active' => 'bool',
        ], 'note' => 'donor.id 0 (N/A) is not imported'],
        'accounts' => ['group' => 'core', 'scope' => 'global', 'source' => 'user', 'columns' => [
            'legacy_user_id' => 'int|null|unique|src:id',
            'name' => 'str:150|src:username|tx:trim',
            'username' => 'str:100|unique|src:username|tx:trim',
            'email' => 'str:190|null|unique|new',
            'password' => 'str:255|src:password|tx:hash',
            'avatar_path' => 'str:255|null|src:ProfilePicture|tx:file',
            'is_active' => 'bool',
            'email_verified_at' => 'datetime|null|new',
            'last_login_at' => 'datetime|null|new',
            'remember_token' => 'str:100|null|new',
        ], 'note' => 'desktop passwords are plain text: they are hashed (bcrypt) during the transfer and never stored as text'],
        'account_center_roles' => ['group' => 'core', 'scope' => 'global', 'source' => 'user', 'unique' => [['account_id', 'center_id', 'role']], 'columns' => [
            'account_id' => 'fk:accounts', 'center_id' => 'fk:centers',
            'role' => 'enum:administrator,data_entry,viewer,finance,monitoring|src:role_id|tx:role',
            'granted_by' => 'fk:accounts|null', 'granted_at' => 'datetime', 'revoked_at' => 'datetime|null',
        ], 'note' => 'L0_Admin and Admin -> administrator, Data -> data_entry, Viewer -> viewer'],
        'account_center_capabilities' => ['group' => 'core', 'scope' => 'global', 'unique' => [['account_id', 'center_id', 'capability']], 'columns' => [
            'account_id' => 'fk:accounts', 'center_id' => 'fk:centers', 'capability' => 'str:80',
            'granted_by' => 'fk:accounts|null', 'granted_at' => 'datetime', 'revoked_at' => 'datetime|null',
        ]],

        // ---------------------------------------------------------------- lookups
        'lookup_legacy_map' => ['group' => 'lookups', 'scope' => 'global', 'unique' => [['center_id', 'lookup_table', 'legacy_id']], 'columns' => [
            'center_id' => 'fk:centers', 'lookup_table' => 'str:40', 'legacy_id' => 'int', 'target_table' => 'str:40', 'target_value' => 'str:40',
        ], 'note' => 'resolves every legacy lookup id (and the ids that became enums) to the new row or enum value'],
        'denominations' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'parish', 'note' => 'desktop label: الطائفة'],
        'areas' => ['group' => 'lookups', 'scope' => 'center_lookup', 'source' => 'street', 'note' => 'desktop: street (الحي/المنطقة)'],
        'nationalities' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'nationality'],
        'relations' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'relation'],
        'marital_statuses' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'maritalstatus'],
        'education_levels' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'education'],
        'education_types' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'educationtype'],
        'education_fields' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'educationfield'],
        'home_types' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'hometype', 'note' => 'mark -> legacy_scoring_rules'],
        'displacement_statuses' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'isdisplaced', 'note' => 'retired question; mark -> legacy_scoring_rules'],
        'bed_statuses' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'beds', 'note' => 'mark -> legacy_scoring_rules'],
        'living_room_statuses' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'livingroom', 'note' => 'mark -> legacy_scoring_rules'],
        'aid_types' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'aid', 'note' => 'seed adds "بدل طاقة شمسية" (desktop column aid_16 means solar allowance, while aid id 16 means other)'],
        'aid_sources' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'aidsource'],
        'aid_periods' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'aidperiod'],
        'expense_types' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'expenses'],
        'income_types' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'income'],
        'asset_types' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'asset'],
        'loss_types' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'loss', 'note' => 'history only; replaced by visit_assets.ownership_status'],
        'building_conditions' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'buildingcondition', 'note' => 'retired section; mark -> legacy_scoring_rules'],
        'building_condition_states' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'buildingconditionstate'],
        'need_types' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'needs'],
        'disease_categories' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'diseasecategory'],
        'diseases' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'disease', 'columns' => [
            'disease_category_id' => 'fk:disease_categories|null|src:diseasecategory_id|tx:lookup',
            'is_fatal' => 'bool|src:isfatal|tx:bool01',
            'is_disability' => 'bool|src:isdisability|tx:bool01',
            'severity_scale' => 'enum:none,general,motor,visual,hearing,cancer|new|ar:نوع سلم الدرجات',
        ]],
        'person_statuses' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'personstate', 'columns' => [
            'is_active_member' => 'bool|src:type|tx:active_type|ar:يُحسب ضمن المستفيدين',
        ]],
        'residences' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'stateaddress'],
        'visit_types' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'visittype', 'columns' => [
            'code' => 'str:30|unique|tx:visit_type_code',
        ], 'note' => 'codes: story, video, me, follow_up, christmas_article, easter_article'],
        'visitors' => ['group' => 'lookups', 'scope' => 'center_lookup', 'source' => 'visitor', 'note' => 'volunteers'],
        'work_kinds' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'workexp', 'note' => 'Average and Needs -> legacy_scoring_rules'],
        'work_positions' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'workposition', 'note' => 'multiplication_factor -> legacy_scoring_rules'],
        'work_places' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'workplace', 'note' => 'multiplication_factor -> legacy_scoring_rules'],
        'work_sectors' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'workfor', 'note' => 'multiplication_factor -> legacy_scoring_rules'],
        'experience_levels' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'experience', 'note' => 'multiplication_factor -> legacy_scoring_rules'],
        'employment_types' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'work_type'],
        'partner_groups' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'partnergroups'],
        'age_ranges' => ['group' => 'lookups', 'scope' => 'lookup', 'source' => 'agerange', 'columns' => [
            'min_age' => 'smallint|null|src:min_age|tx:int', 'max_age' => 'smallint|null|src:max_age|tx:int',
        ]],

        // ---------------------------------------------------------------- families
        'families' => ['group' => 'families', 'scope' => 'center', 'source' => 'family', 'unique' => [['center_id', 'code']], 'columns' => [
            'legacy_old_id' => 'int|null|src:old_id',
            'code' => 'str:10|src:code|tx:trim|ar:رمز العائلة',
            'booklet_number' => 'str:60|null|src:family_number|tx:trim|ar:رقم دفتر العائلة',
            'denomination_id' => 'fk:denominations|null|src:parish_id|tx:lookup|ar:الطائفة',
            'area_id' => 'fk:areas|null|src:street_id|tx:lookup|ar:المنطقة',
            'address' => 'str:200|null|src:address|tx:trim|ar:العنوان',
            'building_no' => 'int|null|src:building_number|ar:رقم البناء',
            'floor' => 'smallint|null|src:floor|ar:الطابق',
            'latitude' => 'dec:9,6|null|src:location_latitude',
            'longitude' => 'dec:9,6|null|src:location_longitude',
            'landline' => 'str:30|null|src:landline|tx:trim|ar:الهاتف الأرضي',
            'mobile' => 'str:30|null|src:mobile|tx:trim|ar:الجوال',
            'lives_with_other_family' => 'bool|src:LivingWithFamily|tx:bool01|ar:تعيش مع عائلة أخرى',
            'notes' => 'text|null|src:Note|tx:trim',
            'partner_notes' => 'text|null|src:partnernote|tx:trim|ar:ملاحظة الشريك',
        ]],
        'family_status_flags' => ['group' => 'families', 'scope' => 'center_detail', 'source' => 'family', 'unique' => [['family_id', 'flag']], 'columns' => [
            'family_id' => 'fk:families',
            'flag' => 'enum:evaluation,approval,pdm,pvm',
            'is_on' => 'bool', 'set_on' => 'date|null', 'set_by_account_id' => 'fk:accounts|null',
            'set_by_legacy_name' => 'str:30|null', 'note' => 'text|null',
        ], 'unpivot' => [
            ['group' => 'evaluation', 'set' => ['flag' => 'evaluation'], 'map' => ['is_on' => 'InEvaluation|tx:bool01', 'set_by_legacy_name' => 'InEvaluationBy|tx:trim', 'set_by_account_id' => 'InEvaluationBy|tx:account_by_name', 'set_on' => 'evaluationdate|tx:date', 'note' => 'evaluationnote|tx:trim'], 'ar' => 'قيد التقييم'],
            ['group' => 'approval', 'set' => ['flag' => 'approval'], 'map' => ['is_on' => 'Approved|tx:bool01', 'set_by_legacy_name' => 'approvedby|tx:trim', 'set_by_account_id' => 'approvedby|tx:account_by_name', 'set_on' => 'approvaldate|tx:date'], 'ar' => 'معتمدة'],
            ['group' => 'pdm', 'set' => ['flag' => 'pdm'], 'map' => ['is_on' => 'PDM|tx:bool01', 'set_by_legacy_name' => 'pdmby|tx:trim', 'set_by_account_id' => 'pdmby|tx:account_by_name', 'set_on' => 'pdmdate|tx:date'], 'ar' => 'PDM'],
            ['group' => 'pvm', 'set' => ['flag' => 'pvm'], 'map' => ['is_on' => 'PVM|tx:bool01', 'set_by_legacy_name' => 'pvmby|tx:trim', 'set_by_account_id' => 'pvmby|tx:account_by_name', 'set_on' => 'pvmdate|tx:date'], 'ar' => 'PVM'],
        ], 'note' => 'replaces 15 columns of family. The Complaint toggle moves to complaints'],
        'family_status_events' => ['group' => 'families', 'scope' => 'center', 'columns' => [
            'family_id' => 'fk:families', 'flag' => 'enum:evaluation,approval,pdm,pvm', 'is_on' => 'bool',
            'note' => 'text|null', 'account_id' => 'fk:accounts|null', 'occurred_at' => 'datetime',
        ], 'note' => 'history of every toggle from now on; the transfer writes one event per imported flag that is on'],
        'family_cohabitations' => ['group' => 'families', 'scope' => 'center', 'source' => 'family_livingwith', 'unique' => [['family_id', 'other_family_id']], 'columns' => [
            'family_id' => 'fk:families|src:family_id1|tx:pair',
            'other_family_id' => 'fk:families|src:family_id2|tx:pair',
            'note' => 'text|null|src:note|tx:trim',
        ], 'note' => 'one row per pair of families, stored with family_id < other_family_id. Source: 688 rows, 683 distinct pairs (5 pairs appear twice; their notes are joined). Rows with an empty family are recorded as exceptions'],
        'family_member_count_snapshots' => ['group' => 'families', 'scope' => 'center', 'source' => 'familymembersnumber', 'indexes' => [['family_id', 'recorded_on']], 'columns' => [
            'family_id' => 'fk:families|src:family_id',
            'beneficiaries_count' => 'smallint|src:NumberOfBeneficiaries',
            'members_count' => 'smallint|src:NumberOfAllMembers',
            'note' => 'str:255|null|src:Note|tx:trim',
            'recorded_on' => 'date|null|src:date|tx:date',
        ]],
        'family_enrollments' => ['group' => 'families', 'scope' => 'center', 'source' => 'family_partner', 'columns' => [
            'family_id' => 'fk:families|src:family_id',
            'partner_program_id' => 'fk:partner_programs|src:partner_donor_id',
            'is_active' => 'bool|src:IsActive|tx:bool01|ar:فعّالة',
            'activated_on' => 'date|null|tx:first_received|ar:تاريخ التفعيل',
            'first_received_on' => 'date|null|tx:first_received|ar:تاريخ أول استلام',
            'deactivated_on' => 'date|null|new',
            'active_guard' => 'bigint|null|unique|gen:IF(is_active = 1 AND deleted_at IS NULL, family_id, NULL)',
        ], 'note' => 'one active enrollment per family across all programs. In the source one family has two active F2F links: the transfer stops on it and the owner chooses which stays active'],

        // ---------------------------------------------------------------- people
        'people' => ['group' => 'people', 'scope' => 'center', 'source' => 'person', 'indexes' => [['national_number'], ['last_name', 'first_name']], 'columns' => [
            'legacy_old_id' => 'int|null|src:old_id',
            'first_name' => 'str:60|null|src:first_name|tx:trim|ar:الاسم',
            'father_name' => 'str:60|null|src:father_name|tx:trim|ar:اسم الأب',
            'last_name' => 'str:60|null|src:last_name|tx:trim|ar:الكنية',
            'first_name_en' => 'str:60|null|src:first_name_e|tx:trim',
            'father_name_en' => 'str:60|null|src:father_name_e|tx:trim',
            'last_name_en' => 'str:60|null|src:last_name_e|tx:trim',
            'birth_date' => 'date|null|src:DOB|tx:date|ar:تاريخ الميلاد',
            'sex' => 'enum:male,female|null|src:sex_id|tx:sex|ar:الجنس',
            'nationality_id' => 'fk:nationalities|null|src:nationality_id|tx:lookup',
            'national_number' => 'str:20|null|src:national_Number|tx:trim|ar:الرقم الوطني',
            'is_beneficiary' => 'bool|src:isBeneficiary|tx:bool01',
            'is_educated' => 'bool|null|src:isEducated|tx:bool01',
            'notes' => 'text|null|src:Note|tx:trim',
        ]],
        'person_educations' => ['group' => 'people', 'scope' => 'center_detail', 'source' => 'person', 'unique' => [['person_id', 'position']], 'columns' => [
            'person_id' => 'fk:people', 'position' => 'tinyint',
            'education_level_id' => 'fk:education_levels|null', 'education_type_id' => 'fk:education_types|null',
            'education_field_id' => 'fk:education_fields|null', 'note' => 'str:100|null',
        ], 'unpivot' => [
            ['group' => 'education_1', 'set' => ['position' => 1], 'map' => ['education_level_id' => 'education_id|tx:lookup', 'education_type_id' => 'educationtype_id|tx:lookup', 'education_field_id' => 'educationfield_id|tx:lookup', 'note' => 'educationnote|tx:trim'], 'ar' => 'التعليم 1'],
            ['group' => 'education_2', 'set' => ['position' => 2], 'map' => ['education_level_id' => 'education_id_2|tx:lookup', 'education_type_id' => 'educationtype_id_2|tx:lookup', 'education_field_id' => 'educationfield_id_2|tx:lookup', 'note' => 'educationnote2|tx:trim'], 'ar' => 'التعليم 2'],
        ], 'note' => 'a row is written only when one of its four values is set'],
        'family_members' => ['group' => 'people', 'scope' => 'center', 'source' => 'person_family', 'unique' => [['family_id', 'person_id']], 'columns' => [
            'family_id' => 'fk:families|src:family_id',
            'person_id' => 'fk:people|src:person_id',
            'relation_id' => 'fk:relations|null|src:relation_id|tx:lookup|ar:صلة القرابة',
            'is_receiver' => 'bool|src:isReceiver|tx:bool01|ar:المستلم (رب الأسرة)',
            'joined_on' => 'date|null|new', 'left_on' => 'date|null|new',
            'receiver_guard' => 'bigint|null|unique|gen:IF(is_receiver = 1 AND deleted_at IS NULL, family_id, NULL)',
        ], 'note' => 'one receiver per family; families with two receivers in the source are listed in M3 for the owner'],
        'person_status_history' => ['group' => 'people', 'scope' => 'center', 'source' => 'person_state', 'columns' => [
            'family_id' => 'fk:families|src:family_id',
            'person_id' => 'fk:people|src:person_id',
            'person_status_id' => 'fk:person_statuses|null|src:personstate_id|tx:lookup|ar:الحالة',
            'status_year_text' => 'str:200|null|src:personstate_year|tx:trim',
            'status_year' => 'smallint|null|src:personstate_year|tx:year|ar:السنة',
            'address_text' => 'str:200|null|src:personstate_address|tx:trim',
            'residence_id' => 'fk:residences|null|src:stateaddress_id|tx:lookup|ar:مكان الإقامة',
            'support_source_id' => 'fk:aid_sources|null|src:aidsource_29|tx:lookup',
            'support_amount' => 'dec:15,2|null|src:aid_amount_29|tx:money|ar:مبلغ الدعم للعائلة',
            'support_period_id' => 'fk:aid_periods|null|src:aidperiod_29|tx:lookup',
            'support_note' => 'str:255|null|src:aid_note_29|tx:trim',
            'recorded_on' => 'date|null|src:date|tx:date',
            'is_current' => 'bool|src:current_state|tx:bool01',
            'note' => 'text|null|src:State_Note|tx:trim',
            'current_guard' => 'bigint|null|gen:IF(is_current = 1 AND deleted_at IS NULL, person_id, NULL)',
        ], 'unique' => [['family_id', 'current_guard']], 'note' => 'one current status per person in each family (274 people have a current status in two families in the source, as the desktop allows)'],
        'person_marital_history' => ['group' => 'people', 'scope' => 'center', 'source' => 'person_maritalstatus', 'columns' => [
            'person_id' => 'fk:people|src:person_id',
            'marital_status_id' => 'fk:marital_statuses|null|src:maritalstatus_id|tx:lookup',
            'recorded_on' => 'date|null|src:date|tx:date',
            'is_current' => 'bool|src:current_state|tx:bool01',
            'current_guard' => 'bigint|null|unique|gen:IF(is_current = 1 AND deleted_at IS NULL, person_id, NULL)',
        ]],

        // ---------------------------------------------------------------- visits
        'visits' => ['group' => 'visits', 'scope' => 'center', 'source' => 'family_visit', 'indexes' => [['family_id', 'visit_type_id'], ['state', 'scheduled_on']], 'columns' => [
            'family_id' => 'fk:families|src:family_id',
            'visit_type_id' => 'fk:visit_types|src:visittype_id|tx:lookup|ar:نوع الزيارة',
            'name' => 'str:60|null|src:visit_name|tx:trim|ar:اسم الزيارة',
            'me_round' => 'tinyint|null|src:visit_name|tx:me_round|ar:رقم جولة M&E',
            'state' => 'enum:scheduled,cancelled,done,cancelled_final|src:visitstate_id|tx:visit_state|ar:حالة الزيارة',
            'scheduled_on' => 'date|null|src:Scedualed_Visit_date|tx:date',
            'scheduled_time' => 'str:20|null|src:Scedualed_Visit_time|tx:trim',
            'visited_on' => 'date|null|src:Visit_date|tx:date',
            'cancel_reason' => 'str:255|null|src:canceled_reason|tx:trim',
            'story' => 'longtext|null|src:story',
            'other_visitors' => 'str:150|null|src:othervisitors|tx:trim',
            'copied_from_visit_id' => 'fk:visits|null|new',
        ]],
        'visit_visitors' => ['group' => 'visits', 'scope' => 'center_detail', 'source' => 'family_visit', 'unique' => [['visit_id', 'visitor_id']], 'columns' => [
            'visit_id' => 'fk:visits', 'visitor_id' => 'fk:visitors', 'position' => 'tinyint',
        ], 'unpivot' => [
            ['group' => 'visitor_1', 'set' => ['position' => 1], 'map' => ['visitor_id' => 'visitor1_id|tx:lookup'], 'ar' => 'متطوع 1'],
            ['group' => 'visitor_2', 'set' => ['position' => 2], 'map' => ['visitor_id' => 'visitor2_id|tx:lookup'], 'ar' => 'متطوع 2'],
        ]],
        'visit_links' => ['group' => 'visits', 'scope' => 'center_detail', 'source' => 'family_visit', 'columns' => [
            'visit_id' => 'fk:visits', 'position' => 'tinyint', 'url' => 'text',
        ], 'unpivot' => [
            ['group' => 'link_1', 'set' => ['position' => 1], 'map' => ['url' => 'link1|tx:trim'], 'ar' => 'رابط 1'],
            ['group' => 'link_2', 'set' => ['position' => 2], 'map' => ['url' => 'link2|tx:trim'], 'ar' => 'رابط 2'],
            ['group' => 'link_3', 'set' => ['position' => 3], 'map' => ['url' => 'link3|tx:trim'], 'ar' => 'رابط 3'],
        ]],
        'visit_households' => ['group' => 'visits', 'scope' => 'center', 'source' => 'family_visitdetails', 'unique' => [['visit_id']], 'columns' => [
            'visit_id' => 'fk:visits|src:family_visit_id',
            // housing
            'home_type_id' => 'fk:home_types|null|src:hometype_id|tx:lookup|ar:الملكية',
            'home_description' => 'str:150|null|src:home_description|tx:trim|ar:وصف المكان',
            'home_denomination_id' => 'fk:denominations|null|src:parish_id_home|tx:lookup|ar:طائفة المنزل',
            'heirs_count' => 'smallint|null|src:heirs_number|ar:عدد الورثة',
            'rooms_count' => 'smallint|null|src:rooms_number|ar:عدد الغرف',
            'displacement_status_id' => 'fk:displacement_statuses|null|src:isdisplaced_id|tx:lookup|retired|ar:النزوح',
            'bed_status_id' => 'fk:bed_statuses|null|src:beds_id|tx:lookup|ar:عدد الأسرّة',
            'living_room_status_id' => 'fk:living_room_statuses|null|src:livingroom_id|tx:lookup|ar:غرفة المعيشة',
            // energy
            'has_generator_subscription' => 'bool|null|src:expenses_7_home|tx:yesno|ar:هل يوجد اشتراك أمبير',
            'generator_amps' => 'dec:10,1|null|src:amper_number_7_home|ar:عدد الأمبيرات',
            'has_battery' => 'bool|null|src:expenses_16_home|tx:yesno|retired|ar:هل يوجد بطارية (القديم)',
            'has_led_battery' => 'bool|null|new|ar:هل يوجد بطارية للإنارة (LED)',
            'has_lithium_battery' => 'bool|null|new|ar:هل يوجد بطارية كبيرة (ليثيوم)',
            'has_solar' => 'bool|null|src:expenses_17_home|tx:yesno|ar:هل يوجد طاقة',
            'solar_amps' => 'dec:10,1|null|src:amper_number_17_home|ar:عدد امبيرات الطاقة',
            'has_electricity' => 'bool|null|src:isElectricity|tx:yesno|retired|ar:هل تصل الكهرباء',
            'electricity_note' => 'str:150|null|src:electricity_note|tx:trim|retired|ar:ملاحظة الكهرباء',
            // assets
            'has_car' => 'bool|null|src:asset_3|tx:yesno|ar:هل يوجد سيارة',
            'has_other_assets' => 'bool|null|src:isAsset|tx:yesno|ar:هل يوجد ممتلكات إضافية',
            // expenses section (retired)
            'food_level' => 'enum:below,average,above|null|src:expenses_1|tx:food_level|retired|ar:مصروف طعام',
            'other_expenses_note' => 'str:100|null|src:expenses_10|tx:trim|retired|ar:مصاريف أخرى',
            'sells_furniture' => 'bool|null|src:SellingFurniture|tx:yesno|retired|ar:هل تبيع أغراض المنزل',
            'sells_basic_furniture' => 'bool|null|src:SellingFurniture_type_id/1|tx:yesno|retired|ar:أغراض أساسية',
            'sells_secondary_furniture' => 'bool|null|src:SellingFurniture_type_id/2|tx:yesno|retired|ar:أغراض ثانوية',
            'savings_status' => 'enum:spending,not_spending,none|null|src:income_11|tx:savings|retired|ar:هل تصرف من المدخرات',
            // income
            'has_fixed_income' => 'bool|null|src:hasincome|tx:yesno|ar:هل يوجد دخل ثابت',
            'has_relatives_support' => 'bool|null|src:income_12|tx:yesno|ar:هل يوجد مساعدة أصدقاء / أقارب',
            'relatives_support_relation_id' => 'fk:relations|null|src:income_relation_id_12|tx:lookup|ar:الصفة الأسرية',
            'relatives_support_residence' => 'str:100|null|src:income_address_12|tx:trim|ar:مكان الإقامة',
            'relatives_support_amount' => 'dec:15,2|null|src:aid_amount_30|tx:money|ar:قيمة مساعدة الأقارب',
            'relatives_support_period_id' => 'fk:aid_periods|null|src:aidperiod_30|tx:lookup|ar:مدة مساعدة الأقارب',
            'working_members_count' => 'smallint|null|new|ar:عدد الأفراد العاملين في المنزل',
            'family_note' => 'text|null|src:family_note|tx:trim|ar:ملاحظة العائلة',
        ], 'note' => 'one row per visit (desktop family_visitdetails, 102 columns). Repeated aid and expense groups move to visit_aids / visit_expenses; devices and building conditions to their own tables'],
        'visit_devices' => ['group' => 'visits', 'scope' => 'center_detail', 'source' => 'family_visitdetails', 'unique' => [['visit_id', 'device']], 'columns' => [
            'visit_id' => 'fk:visits',
            'device' => 'enum:fridge,washing_machine,oven,electric_heater,fan,diesel_heater,air_conditioner',
            'state' => 'enum:none,present,broken|null',
        ], 'unpivot' => [
            ['group' => 'fridge', 'set' => ['device' => 'fridge'], 'map' => ['state' => 'electricaldevices_1|tx:device_state'], 'ar' => 'حالة البراد', 'status' => 'retired'],
            ['group' => 'washing_machine', 'set' => ['device' => 'washing_machine'], 'map' => ['state' => 'electricaldevices_2|tx:device_state'], 'ar' => 'حالة الغسالة', 'status' => 'retired'],
            ['group' => 'oven', 'set' => ['device' => 'oven'], 'map' => ['state' => 'electricaldevices_3|tx:device_state'], 'ar' => 'حالة الفرن', 'status' => 'retired'],
            ['group' => 'electric_heater', 'set' => ['device' => 'electric_heater'], 'map' => ['state' => 'heating_cooling_devices/1|tx:device_present'], 'ar' => 'مدفأة كهربائية', 'status' => 'retired'],
            ['group' => 'fan', 'set' => ['device' => 'fan'], 'map' => ['state' => 'heating_cooling_devices/2|tx:device_present'], 'ar' => 'مروحة', 'status' => 'retired'],
            ['group' => 'diesel_heater', 'set' => ['device' => 'diesel_heater'], 'map' => ['state' => 'heating_cooling_devices/3|tx:device_present'], 'ar' => 'مدفأة مازوت', 'status' => 'retired'],
            ['group' => 'air_conditioner', 'set' => ['device' => 'air_conditioner'], 'map' => ['state' => 'heating_cooling_devices/4|tx:device_present'], 'ar' => 'مكيف', 'status' => 'retired'],
        ], 'note' => 'the whole electrical devices section is retired'],
        'visit_building_conditions' => ['group' => 'visits', 'scope' => 'center_detail', 'source' => 'family_visitdetails', 'unique' => [['visit_id', 'building_condition_id']], 'columns' => [
            'visit_id' => 'fk:visits', 'building_condition_id' => 'fk:building_conditions',
            'state_id' => 'fk:building_condition_states|null', 'raw_value' => 'smallint|null',
        ], 'unpivot' => [
            ['group' => 'humidity', 'set' => ['building_condition' => 'buildingcondition:1'], 'map' => ['state_id' => 'buildingcondition_1|tx:lookup', 'raw_value' => 'buildingcondition_1'], 'ar' => 'رطوبة', 'status' => 'retired'],
            ['group' => 'cracks', 'set' => ['building_condition' => 'buildingcondition:2'], 'map' => ['state_id' => 'buildingcondition_2|tx:lookup', 'raw_value' => 'buildingcondition_2'], 'ar' => 'تشققات', 'status' => 'retired'],
            ['group' => 'glass', 'set' => ['building_condition' => 'buildingcondition:3'], 'map' => ['state_id' => 'buildingcondition_3|tx:lookup', 'raw_value' => 'buildingcondition_3'], 'ar' => 'زجاج مكسور', 'status' => 'retired'],
            ['group' => 'wiring', 'set' => ['building_condition' => 'buildingcondition:5'], 'map' => ['state_id' => 'buildingcondition_5|tx:lookup', 'raw_value' => 'buildingcondition_5'], 'ar' => 'التمديدات الكهربائية', 'status' => 'retired'],
            ['group' => 'plumbing', 'set' => ['building_condition' => 'buildingcondition:8'], 'map' => ['state_id' => 'buildingcondition_8|tx:lookup', 'raw_value' => 'buildingcondition_8'], 'ar' => 'التمديدات الصحية', 'status' => 'retired'],
        ], 'note' => 'retired section. raw_value keeps the stored number until M3 confirms it is a building_condition_states id'],
        'visit_aids' => ['group' => 'visits', 'scope' => 'center_detail', 'source' => 'family_visitdetails + person_visitdetails + person_mp_aid', 'indexes' => [['visit_id', 'aid_type_id']], 'columns' => [
            'visit_id' => 'fk:visits', 'person_id' => 'fk:people|null',
            'microproject_record_id' => 'fk:person_microproject_records|null',
            'context' => 'enum:household,housing,energy,person,microproject',
            'aid_type_id' => 'fk:aid_types',
            'is_received' => 'bool|null', 'aid_source_id' => 'fk:aid_sources|null',
            'amount' => 'dec:15,2|null', 'aid_period_id' => 'fk:aid_periods|null', 'note' => 'str:255|null',
        ], 'unpivot' => [
            // family level — energy and housing (active)
            ['from' => 'family_visitdetails', 'group' => 'aid_4', 'set' => ['context' => 'energy', 'aid_type' => 'aid:4'], 'map' => ['is_received' => 'aid_4|tx:yesno', 'aid_source_id' => 'aidsource_4|tx:lookup', 'amount' => 'aid_amount_4|tx:money', 'aid_period_id' => 'aidperiod_4|tx:lookup'], 'ar' => 'بدل أمبير'],
            ['from' => 'family_visitdetails', 'group' => 'aid_16', 'set' => ['context' => 'energy', 'aid_type' => 'new:solar_allowance'], 'map' => ['is_received' => 'aid_16|tx:yesno', 'aid_source_id' => 'aidsource_16|tx:lookup', 'amount' => 'aid_amount_16|tx:money', 'aid_period_id' => 'aidperiod_16|tx:lookup'], 'ar' => 'بدل طاقة'],
            ['from' => 'family_visitdetails', 'group' => 'aid_5_3_home', 'set' => ['context' => 'housing', 'aid_type' => 'aid:5'], 'map' => ['aid_source_id' => 'aidsource_5_3_home|tx:lookup', 'amount' => 'aid_amount_5_3_home|tx:money', 'aid_period_id' => 'aidperiod_5_3_home|tx:lookup'], 'ar' => 'مساعدة (قرض/آجار)'],
            // family level — aid section (retired: "قسم المساعدات")
            ['from' => 'family_visitdetails', 'group' => 'aid_11', 'set' => ['context' => 'household', 'aid_type' => 'aid:11'], 'map' => ['is_received' => 'aid_11|tx:yesno', 'aid_source_id' => 'aidsource_11|tx:lookup', 'amount' => 'aid_amount_11|tx:money', 'aid_period_id' => 'aidperiod_11|tx:lookup', 'note' => 'aid_note_11|tx:trim'], 'ar' => 'سلة غذائية', 'status' => 'retired'],
            ['from' => 'family_visitdetails', 'group' => 'aid_12', 'set' => ['context' => 'household', 'aid_type' => 'aid:12'], 'map' => ['is_received' => 'aid_12|tx:yesno', 'aid_source_id' => 'aidsource_12|tx:lookup', 'amount' => 'aid_amount_12|tx:money', 'aid_period_id' => 'aidperiod_12|tx:lookup', 'note' => 'aid_note_12|tx:trim'], 'ar' => 'سلة منظفات', 'status' => 'retired'],
            ['from' => 'family_visitdetails', 'group' => 'aid_20', 'set' => ['context' => 'household', 'aid_type' => 'aid:20'], 'map' => ['is_received' => 'aid_20|tx:yesno', 'aid_source_id' => 'aidsource_20|tx:lookup', 'amount' => 'aid_amount_20|tx:money', 'aid_period_id' => 'aidperiod_20|tx:lookup', 'note' => 'aid_note_20|tx:trim'], 'ar' => 'طعام', 'status' => 'retired'],
            ['from' => 'family_visitdetails', 'group' => 'aid_19', 'set' => ['context' => 'household', 'aid_type' => 'aid:19'], 'map' => ['is_received' => 'aid_19|tx:yesno', 'aid_source_id' => 'aidsource_19|tx:lookup', 'amount' => 'aid_amount_19|tx:money', 'aid_period_id' => 'aidperiod_19|tx:lookup', 'note' => 'aid_note_19|tx:trim'], 'ar' => 'رواتب مسنين', 'status' => 'retired'],
            ['from' => 'family_visitdetails', 'group' => 'aid_14', 'set' => ['context' => 'household', 'aid_type' => 'aid:14'], 'map' => ['is_received' => 'aid_14|tx:yesno', 'aid_source_id' => 'aidsource_14|tx:lookup', 'amount' => 'aid_amount_14|tx:money', 'aid_period_id' => 'aidperiod_14|tx:lookup'], 'ar' => 'بدل محروقات', 'status' => 'retired'],
            ['from' => 'family_visitdetails', 'group' => 'aid_17_home', 'set' => ['context' => 'household', 'aid_type' => 'aid:17'], 'map' => ['is_received' => 'aid_17_home|tx:yesno', 'aid_source_id' => 'aidsource_17_home|tx:lookup', 'amount' => 'aid_amount_17_home|tx:money', 'aid_period_id' => 'aidperiod_17_home|tx:lookup', 'note' => 'aid_note_17_home|tx:trim'], 'ar' => 'ترميم', 'status' => 'retired'],
            ['from' => 'family_visitdetails', 'group' => 'aid_16_home', 'set' => ['context' => 'household', 'aid_type' => 'aid:16'], 'map' => ['is_received' => 'aid_16_home|tx:yesno', 'aid_source_id' => 'aidsource_16_home|tx:lookup', 'amount' => 'aid_amount_16_home|tx:money', 'aid_period_id' => 'aidperiod_16_home|tx:lookup', 'note' => 'aid_note_16_home|tx:trim'], 'ar' => 'مساعدة أخرى', 'status' => 'retired'],
            // person level
            ['from' => 'person_visitdetails', 'group' => 'aid_21', 'set' => ['context' => 'person', 'aid_type' => 'aid:21'], 'map' => ['aid_source_id' => 'aidsource_21|tx:lookup', 'amount' => 'aid_amount_21|tx:money', 'aid_period_id' => 'aidperiod_21|tx:lookup'], 'ar' => 'علب أدوية'],
            ['from' => 'person_visitdetails', 'group' => 'aid_1', 'set' => ['context' => 'person', 'aid_type' => 'aid:1'], 'map' => ['is_received' => 'aid_1|tx:yesno', 'aid_source_id' => 'aidsource_1|tx:lookup', 'amount' => 'aid_amount_1|tx:money', 'aid_period_id' => 'aidperiod_1|tx:lookup'], 'ar' => 'مساعدة قيمة دواء'],
            ['from' => 'person_visitdetails', 'group' => 'aid_13', 'set' => ['context' => 'person', 'aid_type' => 'aid:13'], 'map' => ['is_received' => 'aid_13|tx:yesno', 'aid_source_id' => 'aidsource_13|tx:lookup', 'amount' => 'aid_amount_13|tx:money', 'aid_period_id' => 'aidperiod_13|tx:lookup'], 'ar' => 'مساعدة عمليات جراحية'],
            ['from' => 'person_visitdetails', 'group' => 'aid_8', 'set' => ['context' => 'person', 'aid_type' => 'aid:8'], 'map' => ['is_received' => 'aid_8|tx:yesno', 'aid_source_id' => 'aidsource_8|tx:lookup', 'amount' => 'aid_amount_8|tx:money', 'aid_period_id' => 'aidperiod_8|tx:lookup'], 'ar' => 'مساعدة الحليب'],
            ['from' => 'person_visitdetails', 'group' => 'aid_6', 'set' => ['context' => 'person', 'aid_type' => 'aid:6'], 'map' => ['is_received' => 'aid_6|tx:yesno', 'aid_source_id' => 'aidsource_6|tx:lookup', 'amount' => 'aid_amount_6|tx:money', 'aid_period_id' => 'aidperiod_6|tx:lookup'], 'ar' => 'مساعدة الحفاضات'],
            ['from' => 'person_visitdetails', 'group' => 'aid_10', 'set' => ['context' => 'person', 'aid_type' => 'aid:10'], 'map' => ['is_received' => 'aid_10|tx:yesno', 'aid_source_id' => 'aidsource_10|tx:lookup', 'amount' => 'aid_amount_10|tx:money', 'aid_period_id' => 'aidperiod_10|tx:lookup'], 'ar' => 'مساعدة بدل عسكرية'],
            ['from' => 'person_visitdetails', 'group' => 'aid_2', 'set' => ['context' => 'person', 'aid_type' => 'aid:2'], 'map' => ['aid_source_id' => 'aidsource_2|tx:lookup', 'amount' => 'aid_amount_2|tx:money', 'aid_period_id' => 'aidperiod_2|tx:lookup'], 'ar' => 'مساعدة الأقساط'],
            ['from' => 'person_visitdetails', 'group' => 'aid_23', 'set' => ['context' => 'person', 'aid_type' => 'aid:23'], 'map' => ['aid_source_id' => 'aidsource_23|tx:lookup', 'amount' => 'aid_amount_23|tx:money', 'aid_period_id' => 'aidperiod_23|tx:lookup'], 'ar' => 'مساعدة المواصلات'],
            // micro project
            ['from' => 'person_mp_aid', 'group' => 'aid_5_mp', 'set' => ['context' => 'microproject', 'aid_type' => 'aid:5'], 'map' => ['aid_source_id' => 'aidsource_5_mp|tx:lookup', 'amount' => 'aid_amount_5_mp|tx:money', 'aid_period_id' => 'aidperiod_5_mp|tx:lookup'], 'ar' => 'مشروع صغير: آجار'],
            ['from' => 'person_mp_aid', 'group' => 'aid_17_mp', 'set' => ['context' => 'microproject', 'aid_type' => 'aid:17'], 'map' => ['aid_source_id' => 'aidsource_17_mp|tx:lookup', 'amount' => 'aid_amount_17_mp|tx:money', 'aid_period_id' => 'aidperiod_17_mp|tx:lookup'], 'ar' => 'مشروع صغير: ترميم'],
            ['from' => 'person_mp_aid', 'group' => 'aid_22_mp', 'set' => ['context' => 'microproject', 'aid_type' => 'aid:22'], 'map' => ['aid_source_id' => 'aidsource_22_mp|tx:lookup', 'amount' => 'aid_amount_22_mp|tx:money', 'aid_period_id' => 'aidperiod_22_mp|tx:lookup'], 'ar' => 'مشروع صغير: عدة / بضاعة'],
        ], 'note' => 'one row per aid that has any value. Desktop "yes" is stored as 1 or as the aid number (aid_4 = 4)'],
        'visit_expenses' => ['group' => 'visits', 'scope' => 'center_detail', 'source' => 'family_visitdetails + person_visitdetails + person_workexp + person_mp_aid', 'indexes' => [['visit_id', 'expense_type_id']], 'columns' => [
            'visit_id' => 'fk:visits', 'person_id' => 'fk:people|null',
            'work_record_id' => 'fk:person_work_records|null', 'microproject_record_id' => 'fk:person_microproject_records|null',
            'context' => 'enum:household,housing,energy,person,work,microproject',
            'expense_type_id' => 'fk:expense_types',
            'is_used' => 'bool|null', 'frequency' => 'enum:monthly,yearly|null',
            'amount' => 'dec:15,2|null', 'quantity' => 'dec:10,1|null',
        ], 'unpivot' => [
            // housing and energy (active)
            ['from' => 'family_visitdetails', 'group' => 'exp_6_12_home', 'set' => ['context' => 'housing', 'expense_type' => 'expenses:12'], 'map' => ['amount' => 'expenses_amount_6_12_home|tx:money', 'frequency' => 'expensestype_6_12_home|tx:frequency'], 'ar' => 'قيمة القرض/الرهن'],
            ['from' => 'family_visitdetails', 'group' => 'exp_6_home2', 'set' => ['context' => 'housing', 'expense_type' => 'expenses:6'], 'map' => ['amount' => 'expenses_amount_6_home2|tx:money', 'frequency' => 'expensestype_6_home2|tx:frequency'], 'ar' => 'قيمة الآجار'],
            ['from' => 'family_visitdetails', 'group' => 'exp_7_home', 'set' => ['context' => 'energy', 'expense_type' => 'expenses:7'], 'map' => ['amount' => 'expenses_amount_7_home|tx:money'], 'ar' => 'قيمة مصروف الأمبير'],
            // expenses section (retired)
            ['from' => 'family_visitdetails', 'group' => 'exp_3', 'set' => ['context' => 'household', 'expense_type' => 'expenses:3'], 'map' => ['amount' => 'expenses_amount_3|tx:money'], 'ar' => 'مصروف فواتير الهاتف', 'status' => 'retired'],
            ['from' => 'family_visitdetails', 'group' => 'exp_19', 'set' => ['context' => 'household', 'expense_type' => 'expenses:19'], 'map' => ['amount' => 'expenses_amount_19|tx:money'], 'ar' => 'مصروف فواتير المياه', 'status' => 'retired'],
            ['from' => 'family_visitdetails', 'group' => 'exp_20', 'set' => ['context' => 'household', 'expense_type' => 'expenses:20'], 'map' => ['amount' => 'expenses_amount_20|tx:money'], 'ar' => 'مصروف منظفات', 'status' => 'retired'],
            ['from' => 'family_visitdetails', 'group' => 'exp_2_home', 'set' => ['context' => 'household', 'expense_type' => 'expenses:2'], 'map' => ['amount' => 'expenses_amount_2_home|tx:money'], 'ar' => 'مصروف مواصلات', 'status' => 'retired'],
            ['from' => 'family_visitdetails', 'group' => 'exp_11', 'set' => ['context' => 'household', 'expense_type' => 'expenses:11'], 'map' => ['amount' => 'expenses_amount_11|tx:money'], 'ar' => 'مصروف ديون', 'status' => 'retired'],
            ['from' => 'family_visitdetails', 'group' => 'exp_21', 'set' => ['context' => 'household', 'expense_type' => 'expenses:21'], 'map' => ['amount' => 'expenses_amount_21|tx:money'], 'ar' => 'مصروف دخان', 'status' => 'retired'],
            ['from' => 'family_visitdetails', 'group' => 'exp_22', 'set' => ['context' => 'household', 'expense_type' => 'expenses:22'], 'map' => ['amount' => 'expenses_amount_22|tx:money'], 'ar' => 'مصروف حيوانات أليفة', 'status' => 'retired'],
            ['from' => 'family_visitdetails', 'group' => 'exp_10', 'set' => ['context' => 'household', 'expense_type' => 'expenses:10'], 'map' => ['amount' => 'expenses_amount_10|tx:money'], 'ar' => 'قيمة المصاريف الأخرى', 'status' => 'retired'],
            // person level
            ['from' => 'person_visitdetails', 'group' => 'exp_9', 'set' => ['context' => 'person', 'expense_type' => 'expenses:9'], 'map' => ['amount' => 'expenses_amount_9|tx:money', 'frequency' => 'expensestype_9|tx:frequency'], 'ar' => 'مصروف الأدوية'],
            ['from' => 'person_visitdetails', 'group' => 'exp_5', 'set' => ['context' => 'person', 'expense_type' => 'expenses:5'], 'map' => ['amount' => 'expenses_amount_5|tx:money', 'frequency' => 'expensestype_5|tx:frequency'], 'ar' => 'مصروف الحليب'],
            ['from' => 'person_visitdetails', 'group' => 'exp_4', 'set' => ['context' => 'person', 'expense_type' => 'expenses:4'], 'map' => ['amount' => 'expenses_amount_4|tx:money', 'frequency' => 'expensestype_4|tx:frequency'], 'ar' => 'مصروف الحفاضات'],
            ['from' => 'person_visitdetails', 'group' => 'exp_24', 'set' => ['context' => 'person', 'expense_type' => 'expenses:24'], 'map' => ['amount' => 'expenses_amount_24|tx:money', 'frequency' => 'expensestype_24|tx:frequency'], 'ar' => 'مصروف مقدم الرعاية'],
            ['from' => 'person_visitdetails', 'group' => 'exp_8', 'set' => ['context' => 'person', 'expense_type' => 'expenses:8'], 'map' => ['amount' => 'expenses_amount_8|tx:money', 'frequency' => 'expensestype_8|tx:frequency'], 'ar' => 'مصروف أقساط'],
            ['from' => 'person_visitdetails', 'group' => 'exp_2', 'set' => ['context' => 'person', 'expense_type' => 'expenses:2'], 'map' => ['amount' => 'expenses_amount_2|tx:money', 'frequency' => 'expensestype_2|tx:frequency'], 'ar' => 'مصروف مواصلات'],
            // work place
            ['from' => 'person_workexp', 'group' => 'exp_6', 'set' => ['context' => 'work', 'expense_type' => 'expenses:6'], 'map' => ['amount' => 'expenses_amount_6|tx:money', 'frequency' => 'expensestype_6|tx:frequency'], 'ar' => 'مصروف آجار مكان العمل'],
            ['from' => 'person_workexp', 'group' => 'exp_7', 'set' => ['context' => 'work', 'expense_type' => 'expenses:7'], 'map' => ['is_used' => 'expenses_7|tx:yesno', 'amount' => 'expenses_amount_7|tx:money', 'quantity' => 'expensesAmperNumber_7'], 'ar' => 'إنارة العمل: أمبير'],
            ['from' => 'person_workexp', 'group' => 'exp_15', 'set' => ['context' => 'work', 'expense_type' => 'expenses:15'], 'map' => ['is_used' => 'expenses_15|tx:yesno', 'amount' => 'expenses_amount_15|tx:money', 'frequency' => 'expensestype_15|tx:frequency'], 'ar' => 'إنارة العمل: مولدة'],
            ['from' => 'person_workexp', 'group' => 'exp_16', 'set' => ['context' => 'work', 'expense_type' => 'expenses:16'], 'map' => ['is_used' => 'expenses_16|tx:yesno', 'amount' => 'expenses_amount_16|tx:money', 'frequency' => 'expensestype_16|tx:frequency'], 'ar' => 'إنارة العمل: بطارية'],
            ['from' => 'person_workexp', 'group' => 'exp_17', 'set' => ['context' => 'work', 'expense_type' => 'expenses:17'], 'map' => ['is_used' => 'expenses_17|tx:yesno', 'amount' => 'expenses_amount_17|tx:money', 'frequency' => 'expensestype_17|tx:frequency'], 'ar' => 'إنارة العمل: طاقة'],
            ['from' => 'person_workexp', 'group' => 'exp_23', 'set' => ['context' => 'work', 'expense_type' => 'expenses:23'], 'map' => ['is_used' => 'expenses_23|tx:yesno', 'amount' => 'expenses_amount_23|tx:money', 'frequency' => 'expensestype_23|tx:frequency'], 'ar' => 'إنارة العمل: كهرباء'],
            // micro project
            ['from' => 'person_mp_aid', 'group' => 'exp_12_mp', 'set' => ['context' => 'microproject', 'expense_type' => 'expenses:12'], 'map' => ['amount' => 'expenses_amount_12_mp|tx:money', 'frequency' => 'expensestype_12_mp|tx:frequency'], 'ar' => 'مشروع صغير: أقساط'],
        ]],
        'visit_incomes' => ['group' => 'visits', 'scope' => 'center', 'source' => 'family_income', 'columns' => [
            'visit_id' => 'fk:visits|src:visit_id',
            'family_id' => 'fk:families|src:family_id',
            'income_type_id' => 'fk:income_types|null|src:income_id|tx:lookup|ar:نوع الدخل',
            'amount' => 'dec:15,2|null|src:income_amount|tx:money|ar:قيمة الدخل',
            'note' => 'str:150|null|src:income_note|tx:trim',
        ], 'note' => 'family_id is kept because the desktop stores it; a mismatch with the visit family is recorded'],
        'visit_assets' => ['group' => 'visits', 'scope' => 'center', 'source' => 'family_assets', 'columns' => [
            'visit_id' => 'fk:visits|src:visit_id',
            'family_id' => 'fk:families|src:family_id',
            'asset_type_id' => 'fk:asset_types|null|src:asset_id|tx:lookup|ar:نوع الملك',
            'home_type_id' => 'fk:home_types|null|src:hometype_id_asset|tx:lookup|ar:نوع الملكية',
            'rent_cost' => 'dec:15,2|null|src:expenses_amount_6_asset|tx:money|ar:آجار',
            'installment_cost' => 'dec:15,2|null|src:expenses_amount_12_asset|tx:money|ar:قسط',
            'rent_income' => 'dec:15,2|null|src:income_4|tx:money|ar:دخل الإيجار',
            'heirs_count' => 'smallint|null|src:asset_heirs_number|ar:عدد الورثة',
            'address' => 'str:150|null|src:asset_address|tx:trim|ar:العنوان',
            'was_lost' => 'bool|null|src:isLoss|tx:yesno|retired|ar:خسارة في الحرب',
            'loss_note' => 'str:150|null|src:isLoss_note|tx:trim|retired|ar:سبب الخسارة',
            'ownership_status' => 'enum:undamaged,main_income,partially_damaged,heavily_damaged,destroyed,sold|null|new|ar:حالة الملك',
            'sold_year' => 'smallint|null|new|ar:سنة البيع',
        ], 'note' => 'a sold property does not count as owned in criteria and scoring, but search can find "had property and sold it"'],
        'visit_vehicles' => ['group' => 'visits', 'scope' => 'center', 'source' => 'family_cars', 'columns' => [
            'visit_id' => 'fk:visits|src:visit_id',
            'family_id' => 'fk:families|src:family_id',
            'home_type_id' => 'fk:home_types|null|src:asset_hometype_id|tx:lookup|ar:نوع الملكية',
            'usage' => 'enum:public,private|null|src:asset_type|tx:car_usage|ar:عمومي / خاص',
            'release_year' => 'smallint|null|src:asset_release|tx:year|ar:سنة الصنع',
            'note' => 'str:100|null|src:asset_note|tx:trim',
            'fuel_frequency' => 'enum:monthly,yearly|null|src:expensestype_18|tx:frequency',
            'fuel_cost' => 'dec:15,2|null|src:expenses_amount_18|tx:money|ar:مصروف البنزين',
            'was_lost' => 'bool|null|src:loss_4|tx:yesno|retired',
            'loss_note' => 'str:100|null|src:loss_note_4|tx:trim|retired',
        ]],
        'person_visit_records' => ['group' => 'visits', 'scope' => 'center', 'source' => 'person_visitdetails', 'unique' => [['visit_id', 'person_id']], 'columns' => [
            'visit_id' => 'fk:visits|src:family_visit_id',
            'person_id' => 'fk:people|src:person_id',
            'has_disease' => 'bool|null|src:hasdisease|tx:yesno|ar:هل لديه أمراض',
            'has_chronic_medicine' => 'bool|null|src:haschronic_medicine|tx:yesno|ar:هل لديه أدوية دورية مزمنة',
            'receives_medicine_aid' => 'bool|null|src:haschronic_medicine_aid|tx:yesno|ar:هل يتلقى علب أدوية',
            'operation_supplies' => 'str:150|null|src:operation_name_1|tx:trim|ar:ما هي المستلزمات',
            'operation_supplies_cost' => 'dec:15,2|null|src:operation_value_1|tx:money',
            'operation_name' => 'str:150|null|src:operation_name_2|tx:trim|ar:ما هي العملية',
            'operation_cost' => 'dec:15,2|null|src:operation_value_2|tx:money',
            'has_work' => 'bool|null|src:haswork|tx:yesno|ar:هل لديه عمل',
            'has_microproject' => 'bool|null|src:hasmicroproject|tx:yesno|ar:هل استفاد من مشاريع صغيرة',
            'is_student' => 'bool|null|src:isStudent|tx:yesno|ar:هل طالب',
            'note' => 'text|null|src:person_note|tx:trim|ar:ملاحظة الفرد',
            'special_courses_note' => 'str:150|null|src:needs_special_courses|tx:trim',
            'other_needs_note' => 'str:100|null|src:needs_note|tx:trim',
            'extra_note' => 'str:50|null|src:note|tx:trim',
        ]],
        'person_visit_needs' => ['group' => 'visits', 'scope' => 'center_detail', 'source' => 'person_visitdetails', 'unique' => [['person_visit_record_id', 'need_type_id']], 'columns' => [
            'person_visit_record_id' => 'fk:person_visit_records', 'need_type_id' => 'fk:need_types',
        ], 'unpivot' => array_map(fn ($n, $label) => ['group' => "needs_$n", 'set' => ['need_type' => "needs:$n"], 'map' => ['need_type_id' => "needs/$n|tx:need_flag"], 'ar' => "حاجة: $label"], range(0, 12),
            ['غير ذلك', 'حاجات اجتماعية (أنشطة نوادي)', 'دورات تعليمية متخصصة', 'ICDL', 'English', 'تدريب مهني', 'أجهزة دراسية', 'مكان ملائم للدراسة', 'دورات لغات', 'دعم مواهب', 'دعم نفسي تخصصي', 'لغات أخرى', 'مساحة للإبداع']),
            'note' => 'a row only when needs/N = 1'],
        'person_visit_diseases' => ['group' => 'visits', 'scope' => 'center', 'source' => 'person_disease', 'columns' => [
            'person_id' => 'fk:people|src:person_id',
            'visit_id' => 'fk:visits|null|src:visit_id',
            'disease_id' => 'fk:diseases|null|src:disease_id|tx:lookup|ar:المرض',
            'note' => 'str:255|null|src:disease_Note|tx:trim',
            'severity' => 'enum:mild,moderate,severe,complete|null|new|ar:الدرجة (بسيطة/متوسطة/شديدة/كاملة)',
            'is_recovered' => 'bool|null|new|ar:متعافٍ',
        ]],
        'person_work_records' => ['group' => 'visits', 'scope' => 'center', 'source' => 'person_workexp', 'columns' => [
            'person_id' => 'fk:people|src:person_id',
            'visit_id' => 'fk:visits|null|src:visit_id',
            'work_kind_id' => 'fk:work_kinds|null|src:workexp_id|tx:lookup|ar:العمل',
            'work_position_id' => 'fk:work_positions|null|src:workposition_id|tx:lookup',
            'work_sector_id' => 'fk:work_sectors|null|src:workfor_id|tx:lookup',
            'employment_type_id' => 'fk:employment_types|null|src:worktype_id|tx:lookup',
            'experience_level_id' => 'fk:experience_levels|null|src:experience_id|tx:lookup',
            'work_place_id' => 'fk:work_places|null|src:workplace_id|tx:lookup',
            'monthly_wage' => 'dec:15,2|null|src:workexpamount|tx:money|ar:الأجر الشهري',
            'business_name' => 'str:150|null|src:workname|tx:trim|ar:اسم المحل',
            'note' => 'text|null|src:workexpnote|tx:trim|ar:الوصف',
        ]],
        'person_microproject_records' => ['group' => 'visits', 'scope' => 'center', 'source' => 'person_mp_aid', 'columns' => [
            'person_id' => 'fk:people|src:person_id',
            'visit_id' => 'fk:visits|null|src:visit_id',
            'fund_year' => 'smallint|null|src:mp_fundyear|tx:year|ar:سنة التمويل',
        ]],

        // ---------------------------------------------------------------- distributions
        'partners' => ['group' => 'distributions', 'scope' => 'center', 'source' => 'partner', 'columns' => [
            'name_ar' => 'str:100|src:name|tx:trim', 'name_en' => 'str:100|null|src:name_en|tx:trim',
            'partner_group_id' => 'fk:partner_groups|null|src:partnergroup_id|tx:lookup',
            'logo_path' => 'str:255|null|src:logo|tx:file', 'is_active' => 'bool',
        ], 'note' => 'partner.id 0 (N/A) is not imported'],
        'partner_programs' => ['group' => 'distributions', 'scope' => 'center', 'source' => 'partner_donor', 'unique' => [['partner_id', 'program_id']], 'columns' => [
            'partner_id' => 'fk:partners|src:partner_id', 'program_id' => 'fk:programs|src:donor_id|tx:lookup', 'is_active' => 'bool',
        ]],
        'payout_scales' => ['group' => 'distributions', 'scope' => 'center', 'source' => 'segmentsgroup', 'columns' => [
            'name' => 'str:60|src:name|tx:trim', 'is_default' => 'bool|src:IsDefault|tx:bool01',
        ]],
        'payout_scale_steps' => ['group' => 'distributions', 'scope' => 'center', 'source' => 'segmentsgroup_details', 'unique' => [['payout_scale_id', 'members_count']], 'columns' => [
            'payout_scale_id' => 'fk:payout_scales|src:segmentsgroup_id',
            'members_count' => 'smallint|src:NumberOfMembers',
            'amount' => 'dec:15,2|src:amount|tx:money',
        ], 'note' => 'the last step applies to every larger family (desktop rule)'],
        'distributions' => ['group' => 'distributions', 'scope' => 'center', 'source' => 'distribution', 'unique' => [['center_id', 'name']], 'columns' => [
            'program_id' => 'fk:programs|null|tx:program_from_partners',
            'name' => 'str:60|src:name|tx:trim',
            'kind' => 'enum:cash,in_kind|ar:نقدي / عيني',
            'distributed_on' => 'date|null|src:date|tx:date',
            'exchange_rate' => 'dec:14,4|null|src:rate|tx:rate',
            'payout_scale_id' => 'fk:payout_scales|null|src:segmentsgroup_id',
            'notes' => 'text|null|new',
        ]],
        'distribution_items' => ['group' => 'distributions', 'scope' => 'center', 'columns' => [
            'distribution_id' => 'fk:distributions', 'item_name' => 'str:150', 'unit' => 'str:40',
            'quantity' => 'dec:10,2', 'basis' => 'enum:per_family,per_member',
        ], 'note' => 'in-kind distributions (food baskets, mattresses...)'],
        'distribution_partners' => ['group' => 'distributions', 'scope' => 'center', 'source' => 'partner_distribution', 'unique' => [['distribution_id', 'partner_program_id']], 'columns' => [
            'distribution_id' => 'fk:distributions|src:distribution_id',
            'partner_program_id' => 'fk:partner_programs|src:partner_donor_id',
            'admin_cost' => 'dec:15,2|null|src:admincost|tx:money|ar:المبالغ الإدارية',
            'received_amount' => 'dec:15,2|null|src:delivered|tx:money|ar:المبلغ المسلم للكنيسة (الوارد)',
            'list_approved' => 'bool|src:listapproved|tx:bool01',
            'list_approved_at' => 'datetime|null|new', 'list_approved_by' => 'fk:accounts|null|new',
            'receipt_approved' => 'bool|src:recievedmoneyapproved|tx:bool01',
            'receipt_approved_at' => 'datetime|null|new', 'receipt_approved_by' => 'fk:accounts|null|new',
        ]],
        'distribution_slots' => ['group' => 'distributions', 'scope' => 'center', 'source' => 'partner_distribution_date', 'columns' => [
            'distribution_partner_id' => 'fk:distribution_partners|src:partner_distribution_id',
            'slot_date' => 'date|null|src:date|tx:date', 'slot_time' => 'str:100|null|src:time|tx:trim',
        ]],
        'payout_list_items' => ['group' => 'distributions', 'scope' => 'center', 'source' => 'signature_list', 'indexes' => [['family_id']], 'columns' => [
            'distribution_partner_id' => 'fk:distribution_partners|src:partner_distribution_id',
            'family_id' => 'fk:families|src:family_id',
            'members_count' => 'smallint|src:NumberOfBeneficiaries|ar:عدد المستفيدين',
            'amount' => 'dec:15,2|null|tx:payout_amount|ar:المبلغ (مجمّد عند الاعتماد)',
            'items' => 'json|null|new',
            'is_received' => 'bool|src:RecievedMoney|tx:bool01|ar:استلم',
            'received_at' => 'datetime|null|new', 'received_by' => 'fk:accounts|null|new',
            'receipt_method' => 'enum:legacy,manual,signature|null|tx:receipt_method',
            'signature_path' => 'str:255|null|new', 'manual_reason' => 'str:255|null|new',
        ], 'note' => 'no unique key on (list, family): 405 lists in the source contain the same family twice and the desktop pays and counts both rows. M3 lists them for the owner'],
        'distribution_attachments' => ['group' => 'distributions', 'scope' => 'center', 'columns' => [
            'distribution_id' => 'fk:distributions', 'distribution_partner_id' => 'fk:distribution_partners|null',
            'file_path' => 'str:255', 'original_name' => 'str:255', 'mime_type' => 'str:100', 'size_bytes' => 'int',
        ], 'note' => 'signed paper lists (PDF) and other files, viewable and downloadable per distribution and partner'],
        'partner_year_closings' => ['group' => 'distributions', 'scope' => 'center', 'unique' => [['partner_id', 'fiscal_year']], 'columns' => [
            'partner_id' => 'fk:partners', 'fiscal_year' => 'smallint',
            'opening_balance' => 'dec:15,2', 'closing_balance' => 'dec:15,2',
            'carried_amount' => 'dec:15,2', 'kept_amount' => 'dec:15,2',
            'closed_at' => 'datetime', 'closed_by' => 'fk:accounts', 'note' => 'text|null',
        ], 'note' => 'balance = received_amount - admin_cost - paid to families (received rows), per partner and year. carried_amount becomes the next year opening balance'],
        'partner_balance_adjustments' => ['group' => 'distributions', 'scope' => 'center', 'columns' => [
            'partner_id' => 'fk:partners', 'fiscal_year' => 'smallint', 'amount' => 'dec:15,2',
            'reason' => 'str:255', 'account_id' => 'fk:accounts',
        ]],

        // ---------------------------------------------------------------- scoring
        'legacy_scoring_rules' => ['group' => 'scoring', 'scope' => 'global', 'source' => '*_marks + hometype + isdisplaced + beds + livingroom + buildingcondition + electricaldavices + sex + workexp + workfor + workplace + workposition + experience', 'indexes' => [['factor']], 'columns' => [
            'factor' => 'str:60', 'option_key' => 'str:40|null', 'members_count' => 'smallint|null',
            'range_min' => 'dec:15,2|null', 'range_max' => 'dec:15,2|null',
            'mark' => 'dec:10,4', 'note' => 'str:255|null', 'is_active' => 'bool',
        ], 'note' => 'read-only archive: every weight the desktop family_marks procedure read, kept to explain the archived marks. Nothing computes with it'],
        'legacy_family_scores' => ['group' => 'scoring', 'scope' => 'center', 'source' => 'tmarks', 'unique' => [['visit_id']], 'columns' => [
            'family_id' => 'fk:families|src:Family_ID',
            'visit_id' => 'fk:visits|src:Visit_ID',
            'final_mark' => 'dec:12,4|null|src:Final_Mark',
            'parts' => 'json|src:*|tx:score_snapshot',
        ], 'note' => 'read-only archive of the desktop marks, one row per tmarks row, shown on the old visit. New visits have no score'],
        'eligibility_criteria' => ['group' => 'scoring', 'scope' => 'global', 'columns' => [
            'program_id' => 'fk:programs|null', 'year' => 'smallint', 'name_ar' => 'str:255', 'name_en' => 'str:255|null',
            'sort_order' => 'int', 'is_active' => 'bool',
        ], 'note' => 'seeded with the four 2026 F2F criteria'],
        'eligibility_conditions' => ['group' => 'scoring', 'scope' => 'global', 'columns' => [
            'criterion_id' => 'fk:eligibility_criteria',
            'field' => 'str:60', 'operator' => 'enum:eq,neq,gte,lte,between,in,not_in,is_true,is_false',
            'value' => 'json|null', 'is_exclusion' => 'bool', 'note' => 'str:255|null',
        ], 'note' => 'fields are fixed in code (receiver_age, receiver_sex, receiver_marital_status, members_count, owns_second_property, has_microproject, has_solar_not_from_charity, has_serious_disease...); the values are editable'],

        // ---------------------------------------------------------------- complaints
        'complaints' => ['group' => 'complaints', 'scope' => 'center', 'source' => 'family', 'indexes' => [['status'], ['received_on']], 'columns' => [
            'family_id' => 'fk:families|src:id',
            'received_on' => 'date|null|src:complaintdate|tx:date|ar:التاريخ',
            'description' => 'text|null|src:complaintnote|tx:trim|ar:ملاحظات الشكوى',
            'within_criteria' => 'enum:not_studied,yes,no|ar:تقييم العائلة (داخل المعيار)',
            'is_priority' => 'bool|ar:أولوية',
            'outcome' => 'str:255|null|ar:استفادة بعد الشكوى',
            'status' => 'enum:new,under_review,closed|src:Complaint|tx:complaint',
            'assigned_to' => 'fk:accounts|null', 'resolved_at' => 'datetime|null', 'resolved_by' => 'fk:accounts|null',
            'legacy_reported_by' => 'str:30|null|src:complaintby|tx:trim',
        ], 'note' => 'a legacy complaint row is created for each family with Complaint = 1 or a complaint note. Rows of "شكاوي F2F.xlsx" are imported with --complaints-file'],
        'complaint_updates' => ['group' => 'complaints', 'scope' => 'center', 'columns' => [
            'complaint_id' => 'fk:complaints', 'note' => 'text', 'status' => 'enum:new,under_review,closed|null',
            'account_id' => 'fk:accounts|null', 'occurred_at' => 'datetime',
        ]],

        // ---------------------------------------------------------------- audit
        'account_audit_events' => ['group' => 'audit', 'scope' => 'global', 'indexes' => [['event_type', 'occurred_at'], ['subject_type', 'subject_id']], 'columns' => [
            'account_id' => 'fk:accounts|null', 'center_id' => 'fk:centers|null',
            'event_type' => 'str:60', 'outcome' => 'str:20', 'subject_type' => 'str:60|null', 'subject_id' => 'bigint|null',
            'details' => 'json|null', 'ip' => 'str:45|null', 'user_agent' => 'str:255|null', 'occurred_at' => 'datetime',
        ]],
        'legacy_audit_log' => ['group' => 'audit', 'scope' => 'center', 'source' => 'log', 'indexes' => [['occurred_on'], ['legacy_username']], 'columns' => [
            'occurred_on' => 'date|null|src:date|tx:date',
            'legacy_username' => 'str:255|null|src:user|tx:trim',
            'account_id' => 'fk:accounts|null|src:user|tx:account_by_name',
            'screen' => 'str:255|null|src:form_name', 'action' => 'str:255|null|src:title',
            'affected_id' => 'str:50|null|src:affected_id', 'details' => 'str:100|null|src:details',
            'additional_details' => 'str:100|null|src:additionaldetails', 'sql_text' => 'longtext|null|src:query',
        ], 'note' => 'read-only archive of the desktop log'],
        'migration_runs' => ['group' => 'audit', 'scope' => 'global', 'columns' => [
            'center_id' => 'fk:centers', 'source_database' => 'str:64', 'archive_sha256' => 'char:64',
            'status' => 'enum:running,succeeded,failed', 'started_at' => 'datetime', 'finished_at' => 'datetime|null', 'report' => 'json|null',
        ]],
        'migration_exceptions' => ['group' => 'audit', 'scope' => 'global', 'indexes' => [['source_table', 'source_id']], 'columns' => [
            'migration_run_id' => 'fk:migration_runs', 'source_table' => 'str:64', 'source_id' => 'str:40',
            'source_column' => 'str:64|null', 'value' => 'text|null', 'reason' => 'str:255', 'resolution' => 'str:255|null',
        ]],
    ],

    // legacy sources fully imported elsewhere: lookups that became enums or scoring rules
    'folded' => [
        'sex' => 'people.sex enum; mark -> legacy_scoring_rules',
        'foodaverage' => 'visit_households.food_level enum',
        'cartype' => 'visit_vehicles.usage enum',
        'visitstate' => 'visits.state enum',
        'expensestype' => 'frequency enum (monthly, yearly)',
        'role' => 'account_center_roles.role enum',
        'electricaldavices' => 'visit_devices.device enum; mark -> legacy_scoring_rules',
        'aid_marks' => 'legacy_scoring_rules', 'assetloos_marks' => 'legacy_scoring_rules', 'babies_marks' => 'legacy_scoring_rules',
        'children_marks' => 'legacy_scoring_rules', 'disability_marks' => 'legacy_scoring_rules', 'disease_marks' => 'legacy_scoring_rules',
        'elderlies_marks' => 'legacy_scoring_rules', 'expenses_marks' => 'legacy_scoring_rules', 'fataldisease_marks' => 'legacy_scoring_rules',
        'goveducation_marks' => 'legacy_scoring_rules', 'income_marks' => 'legacy_scoring_rules', 'nongoveducation_marks' => 'legacy_scoring_rules',
        'numofmembers_marks' => 'legacy_scoring_rules', 'savings_marks' => 'legacy_scoring_rules', 'sellingfurniture_marks' => 'legacy_scoring_rules',
        'soldier_marks' => 'legacy_scoring_rules', 'students_marks' => 'legacy_scoring_rules', 'youngfamily_marks' => 'legacy_scoring_rules',
    ],

    // legacy tables and columns that are not imported (they stay in the archived SQL with its SHA-256)
    'not_imported' => [
        'version' => 'desktop client version gate',
        'backgrounds' => 'desktop home background image',
        'familyvisitstate' => 'unused (only in commented desktop code)',
        'family_statistics' => 'static labels with zero numbers, not used by any screen',
        't5' => 'scratch table rebuilt by Partner_Distribution', 't20' => 'scratch table of family_marks',
        't21' => 'scratch table of family_marks', 't22' => 'scratch table of family_marks', 't23' => 'scratch table of family_marks',
        'f3' => 'scratch table of Compare_Distributions',
        'fix_buildingcondition' => 'one-time repair copy; M3 checks it matches family_visitdetails before it is dropped',
        'fix_fa_income' => 'one-time repair copy; M3 checks it matches family_income before it is dropped',
    ],
    'not_imported_columns' => [
        'user.islogedin' => 'desktop single-session lock', 'user.pc_name' => 'desktop machine name',
    ],
    // lookup columns read by the scoring procedure: archived as legacy_scoring_rules rows
    'scoring_columns' => [
        'hometype.mark', 'isdisplaced.mark', 'beds.mark', 'livingroom.mark', 'buildingcondition.mark',
        'sex.mark', 'workexp.Average', 'workexp.Needs', 'workfor.multiplication_factor',
        'workplace.multiplication_factor', 'workposition.multiplication_factor', 'experience.multiplication_factor',
    ],
];
