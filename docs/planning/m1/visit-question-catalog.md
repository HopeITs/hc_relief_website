# كتالوج أسئلة الزيارة — F2F

مولَّد من `unified-schema-v11.php` بواسطة `build-schema.php` (SHA-256 `490741389d349817c10af03df1d75d88d3590b3d824562170fc6c3d94fcea8c3`). لا يُعدَّل يدوياً.

كل سؤال في استبيان الزيارة القديم، ومكانه في الهيكل الجديد، وحالته بحسب طلبات التعديل (2026-12-08).

## `visits`

| السؤال | العمود القديم | المكان الجديد | الحالة |
|---|---|---|---|
| نوع الزيارة | `family_visit.visittype_id` | `visits.visit_type_id` | يبقى |
| اسم الزيارة | `family_visit.visit_name` | `visits.name` | يبقى |
| رقم جولة M&E | `family_visit.visit_name` | `visits.me_round` | يبقى |
| حالة الزيارة | `family_visit.visitstate_id` | `visits.state` | يبقى |

## `visit_visitors`

| السؤال | العمود القديم | المكان الجديد | الحالة |
|---|---|---|---|
| متطوع 1 | `family_visit.visitor1_id` | `visit_visitors (position=1)` | يبقى |
| متطوع 2 | `family_visit.visitor2_id` | `visit_visitors (position=2)` | يبقى |

## `visit_links`

| السؤال | العمود القديم | المكان الجديد | الحالة |
|---|---|---|---|
| رابط 1 | `family_visit.link1` | `visit_links (position=1)` | يبقى |
| رابط 2 | `family_visit.link2` | `visit_links (position=2)` | يبقى |
| رابط 3 | `family_visit.link3` | `visit_links (position=3)` | يبقى |

## `visit_households`

| السؤال | العمود القديم | المكان الجديد | الحالة |
|---|---|---|---|
| الملكية | `family_visitdetails.hometype_id` | `visit_households.home_type_id` | يبقى |
| وصف المكان | `family_visitdetails.home_description` | `visit_households.home_description` | يبقى |
| طائفة المنزل | `family_visitdetails.parish_id_home` | `visit_households.home_denomination_id` | يبقى |
| عدد الورثة | `family_visitdetails.heirs_number` | `visit_households.heirs_count` | يبقى |
| عدد الغرف | `family_visitdetails.rooms_number` | `visit_households.rooms_count` | يبقى |
| النزوح | `family_visitdetails.isdisplaced_id` | `visit_households.displacement_status_id` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| عدد الأسرّة | `family_visitdetails.beds_id` | `visit_households.bed_status_id` | يبقى |
| غرفة المعيشة | `family_visitdetails.livingroom_id` | `visit_households.living_room_status_id` | يبقى |
| هل يوجد اشتراك أمبير | `family_visitdetails.expenses_7_home` | `visit_households.has_generator_subscription` | يبقى |
| عدد الأمبيرات | `family_visitdetails.amper_number_7_home` | `visit_households.generator_amps` | يبقى |
| هل يوجد بطارية (القديم) | `family_visitdetails.expenses_16_home` | `visit_households.has_battery` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| هل يوجد بطارية للإنارة (LED) | `—` | `visit_households.has_led_battery` | جديد |
| هل يوجد بطارية كبيرة (ليثيوم) | `—` | `visit_households.has_lithium_battery` | جديد |
| هل يوجد طاقة | `family_visitdetails.expenses_17_home` | `visit_households.has_solar` | يبقى |
| عدد امبيرات الطاقة | `family_visitdetails.amper_number_17_home` | `visit_households.solar_amps` | يبقى |
| هل تصل الكهرباء | `family_visitdetails.isElectricity` | `visit_households.has_electricity` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| ملاحظة الكهرباء | `family_visitdetails.electricity_note` | `visit_households.electricity_note` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| هل يوجد سيارة | `family_visitdetails.asset_3` | `visit_households.has_car` | يبقى |
| هل يوجد ممتلكات إضافية | `family_visitdetails.isAsset` | `visit_households.has_other_assets` | يبقى |
| مصروف طعام | `family_visitdetails.expenses_1` | `visit_households.food_level` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| مصاريف أخرى | `family_visitdetails.expenses_10` | `visit_households.other_expenses_note` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| هل تبيع أغراض المنزل | `family_visitdetails.SellingFurniture` | `visit_households.sells_furniture` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| أغراض أساسية | `family_visitdetails.SellingFurniture_type_id/1` | `visit_households.sells_basic_furniture` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| أغراض ثانوية | `family_visitdetails.SellingFurniture_type_id/2` | `visit_households.sells_secondary_furniture` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| هل تصرف من المدخرات | `family_visitdetails.income_11` | `visit_households.savings_status` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| هل يوجد دخل ثابت | `family_visitdetails.hasincome` | `visit_households.has_fixed_income` | يبقى |
| هل يوجد مساعدة أصدقاء / أقارب | `family_visitdetails.income_12` | `visit_households.has_relatives_support` | يبقى |
| الصفة الأسرية | `family_visitdetails.income_relation_id_12` | `visit_households.relatives_support_relation_id` | يبقى |
| مكان الإقامة | `family_visitdetails.income_address_12` | `visit_households.relatives_support_residence` | يبقى |
| قيمة مساعدة الأقارب | `family_visitdetails.aid_amount_30` | `visit_households.relatives_support_amount` | يبقى |
| مدة مساعدة الأقارب | `family_visitdetails.aidperiod_30` | `visit_households.relatives_support_period_id` | يبقى |
| عدد الأفراد العاملين في المنزل | `—` | `visit_households.working_members_count` | جديد |
| ملاحظة العائلة | `family_visitdetails.family_note` | `visit_households.family_note` | يبقى |

## `visit_devices`

| السؤال | العمود القديم | المكان الجديد | الحالة |
|---|---|---|---|
| حالة البراد | `family_visitdetails.electricaldevices_1` | `visit_devices (device=fridge)` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| حالة الغسالة | `family_visitdetails.electricaldevices_2` | `visit_devices (device=washing_machine)` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| حالة الفرن | `family_visitdetails.electricaldevices_3` | `visit_devices (device=oven)` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| مدفأة كهربائية | `family_visitdetails.heating_cooling_devices/1` | `visit_devices (device=electric_heater)` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| مروحة | `family_visitdetails.heating_cooling_devices/2` | `visit_devices (device=fan)` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| مدفأة مازوت | `family_visitdetails.heating_cooling_devices/3` | `visit_devices (device=diesel_heater)` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| مكيف | `family_visitdetails.heating_cooling_devices/4` | `visit_devices (device=air_conditioner)` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |

## `visit_building_conditions`

| السؤال | العمود القديم | المكان الجديد | الحالة |
|---|---|---|---|
| رطوبة | `family_visitdetails.buildingcondition_1, family_visitdetails.buildingcondition_1` | `visit_building_conditions (building_condition=buildingcondition:1)` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| تشققات | `family_visitdetails.buildingcondition_2, family_visitdetails.buildingcondition_2` | `visit_building_conditions (building_condition=buildingcondition:2)` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| زجاج مكسور | `family_visitdetails.buildingcondition_3, family_visitdetails.buildingcondition_3` | `visit_building_conditions (building_condition=buildingcondition:3)` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| التمديدات الكهربائية | `family_visitdetails.buildingcondition_5, family_visitdetails.buildingcondition_5` | `visit_building_conditions (building_condition=buildingcondition:5)` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| التمديدات الصحية | `family_visitdetails.buildingcondition_8, family_visitdetails.buildingcondition_8` | `visit_building_conditions (building_condition=buildingcondition:8)` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |

## `visit_aids`

| السؤال | العمود القديم | المكان الجديد | الحالة |
|---|---|---|---|
| بدل أمبير | `family_visitdetails.aid_4, family_visitdetails.aidsource_4, family_visitdetails.aid_amount_4, family_visitdetails.aidperiod_4` | `visit_aids (context=energy, aid_type=aid:4)` | يبقى |
| بدل طاقة | `family_visitdetails.aid_16, family_visitdetails.aidsource_16, family_visitdetails.aid_amount_16, family_visitdetails.aidperiod_16` | `visit_aids (context=energy, aid_type=new:solar_allowance)` | يبقى |
| مساعدة (قرض/آجار) | `family_visitdetails.aidsource_5_3_home, family_visitdetails.aid_amount_5_3_home, family_visitdetails.aidperiod_5_3_home` | `visit_aids (context=housing, aid_type=aid:5)` | يبقى |
| سلة غذائية | `family_visitdetails.aid_11, family_visitdetails.aidsource_11, family_visitdetails.aid_amount_11, family_visitdetails.aidperiod_11, family_visitdetails.aid_note_11` | `visit_aids (context=household, aid_type=aid:11)` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| سلة منظفات | `family_visitdetails.aid_12, family_visitdetails.aidsource_12, family_visitdetails.aid_amount_12, family_visitdetails.aidperiod_12, family_visitdetails.aid_note_12` | `visit_aids (context=household, aid_type=aid:12)` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| طعام | `family_visitdetails.aid_20, family_visitdetails.aidsource_20, family_visitdetails.aid_amount_20, family_visitdetails.aidperiod_20, family_visitdetails.aid_note_20` | `visit_aids (context=household, aid_type=aid:20)` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| رواتب مسنين | `family_visitdetails.aid_19, family_visitdetails.aidsource_19, family_visitdetails.aid_amount_19, family_visitdetails.aidperiod_19, family_visitdetails.aid_note_19` | `visit_aids (context=household, aid_type=aid:19)` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| بدل محروقات | `family_visitdetails.aid_14, family_visitdetails.aidsource_14, family_visitdetails.aid_amount_14, family_visitdetails.aidperiod_14` | `visit_aids (context=household, aid_type=aid:14)` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| ترميم | `family_visitdetails.aid_17_home, family_visitdetails.aidsource_17_home, family_visitdetails.aid_amount_17_home, family_visitdetails.aidperiod_17_home, family_visitdetails.aid_note_17_home` | `visit_aids (context=household, aid_type=aid:17)` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| مساعدة أخرى | `family_visitdetails.aid_16_home, family_visitdetails.aidsource_16_home, family_visitdetails.aid_amount_16_home, family_visitdetails.aidperiod_16_home, family_visitdetails.aid_note_16_home` | `visit_aids (context=household, aid_type=aid:16)` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| علب أدوية | `person_visitdetails.aidsource_21, person_visitdetails.aid_amount_21, person_visitdetails.aidperiod_21` | `visit_aids (context=person, aid_type=aid:21)` | يبقى |
| مساعدة قيمة دواء | `person_visitdetails.aid_1, person_visitdetails.aidsource_1, person_visitdetails.aid_amount_1, person_visitdetails.aidperiod_1` | `visit_aids (context=person, aid_type=aid:1)` | يبقى |
| مساعدة عمليات جراحية | `person_visitdetails.aid_13, person_visitdetails.aidsource_13, person_visitdetails.aid_amount_13, person_visitdetails.aidperiod_13` | `visit_aids (context=person, aid_type=aid:13)` | يبقى |
| مساعدة الحليب | `person_visitdetails.aid_8, person_visitdetails.aidsource_8, person_visitdetails.aid_amount_8, person_visitdetails.aidperiod_8` | `visit_aids (context=person, aid_type=aid:8)` | يبقى |
| مساعدة الحفاضات | `person_visitdetails.aid_6, person_visitdetails.aidsource_6, person_visitdetails.aid_amount_6, person_visitdetails.aidperiod_6` | `visit_aids (context=person, aid_type=aid:6)` | يبقى |
| مساعدة بدل عسكرية | `person_visitdetails.aid_10, person_visitdetails.aidsource_10, person_visitdetails.aid_amount_10, person_visitdetails.aidperiod_10` | `visit_aids (context=person, aid_type=aid:10)` | يبقى |
| مساعدة الأقساط | `person_visitdetails.aidsource_2, person_visitdetails.aid_amount_2, person_visitdetails.aidperiod_2` | `visit_aids (context=person, aid_type=aid:2)` | يبقى |
| مساعدة المواصلات | `person_visitdetails.aidsource_23, person_visitdetails.aid_amount_23, person_visitdetails.aidperiod_23` | `visit_aids (context=person, aid_type=aid:23)` | يبقى |
| مشروع صغير: آجار | `person_mp_aid.aidsource_5_mp, person_mp_aid.aid_amount_5_mp, person_mp_aid.aidperiod_5_mp` | `visit_aids (context=microproject, aid_type=aid:5)` | يبقى |
| مشروع صغير: ترميم | `person_mp_aid.aidsource_17_mp, person_mp_aid.aid_amount_17_mp, person_mp_aid.aidperiod_17_mp` | `visit_aids (context=microproject, aid_type=aid:17)` | يبقى |
| مشروع صغير: عدة / بضاعة | `person_mp_aid.aidsource_22_mp, person_mp_aid.aid_amount_22_mp, person_mp_aid.aidperiod_22_mp` | `visit_aids (context=microproject, aid_type=aid:22)` | يبقى |

## `visit_expenses`

| السؤال | العمود القديم | المكان الجديد | الحالة |
|---|---|---|---|
| قيمة القرض/الرهن | `family_visitdetails.expenses_amount_6_12_home, family_visitdetails.expensestype_6_12_home` | `visit_expenses (context=housing, expense_type=expenses:12)` | يبقى |
| قيمة الآجار | `family_visitdetails.expenses_amount_6_home2, family_visitdetails.expensestype_6_home2` | `visit_expenses (context=housing, expense_type=expenses:6)` | يبقى |
| قيمة مصروف الأمبير | `family_visitdetails.expenses_amount_7_home` | `visit_expenses (context=energy, expense_type=expenses:7)` | يبقى |
| مصروف فواتير الهاتف | `family_visitdetails.expenses_amount_3` | `visit_expenses (context=household, expense_type=expenses:3)` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| مصروف فواتير المياه | `family_visitdetails.expenses_amount_19` | `visit_expenses (context=household, expense_type=expenses:19)` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| مصروف منظفات | `family_visitdetails.expenses_amount_20` | `visit_expenses (context=household, expense_type=expenses:20)` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| مصروف مواصلات | `family_visitdetails.expenses_amount_2_home` | `visit_expenses (context=household, expense_type=expenses:2)` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| مصروف ديون | `family_visitdetails.expenses_amount_11` | `visit_expenses (context=household, expense_type=expenses:11)` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| مصروف دخان | `family_visitdetails.expenses_amount_21` | `visit_expenses (context=household, expense_type=expenses:21)` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| مصروف حيوانات أليفة | `family_visitdetails.expenses_amount_22` | `visit_expenses (context=household, expense_type=expenses:22)` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| قيمة المصاريف الأخرى | `family_visitdetails.expenses_amount_10` | `visit_expenses (context=household, expense_type=expenses:10)` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| مصروف الأدوية | `person_visitdetails.expenses_amount_9, person_visitdetails.expensestype_9` | `visit_expenses (context=person, expense_type=expenses:9)` | يبقى |
| مصروف الحليب | `person_visitdetails.expenses_amount_5, person_visitdetails.expensestype_5` | `visit_expenses (context=person, expense_type=expenses:5)` | يبقى |
| مصروف الحفاضات | `person_visitdetails.expenses_amount_4, person_visitdetails.expensestype_4` | `visit_expenses (context=person, expense_type=expenses:4)` | يبقى |
| مصروف مقدم الرعاية | `person_visitdetails.expenses_amount_24, person_visitdetails.expensestype_24` | `visit_expenses (context=person, expense_type=expenses:24)` | يبقى |
| مصروف أقساط | `person_visitdetails.expenses_amount_8, person_visitdetails.expensestype_8` | `visit_expenses (context=person, expense_type=expenses:8)` | يبقى |
| مصروف مواصلات | `person_visitdetails.expenses_amount_2, person_visitdetails.expensestype_2` | `visit_expenses (context=person, expense_type=expenses:2)` | يبقى |
| مصروف آجار مكان العمل | `person_workexp.expenses_amount_6, person_workexp.expensestype_6` | `visit_expenses (context=work, expense_type=expenses:6)` | يبقى |
| إنارة العمل: أمبير | `person_workexp.expenses_7, person_workexp.expenses_amount_7, person_workexp.expensesAmperNumber_7` | `visit_expenses (context=work, expense_type=expenses:7)` | يبقى |
| إنارة العمل: مولدة | `person_workexp.expenses_15, person_workexp.expenses_amount_15, person_workexp.expensestype_15` | `visit_expenses (context=work, expense_type=expenses:15)` | يبقى |
| إنارة العمل: بطارية | `person_workexp.expenses_16, person_workexp.expenses_amount_16, person_workexp.expensestype_16` | `visit_expenses (context=work, expense_type=expenses:16)` | يبقى |
| إنارة العمل: طاقة | `person_workexp.expenses_17, person_workexp.expenses_amount_17, person_workexp.expensestype_17` | `visit_expenses (context=work, expense_type=expenses:17)` | يبقى |
| إنارة العمل: كهرباء | `person_workexp.expenses_23, person_workexp.expenses_amount_23, person_workexp.expensestype_23` | `visit_expenses (context=work, expense_type=expenses:23)` | يبقى |
| مشروع صغير: أقساط | `person_mp_aid.expenses_amount_12_mp, person_mp_aid.expensestype_12_mp` | `visit_expenses (context=microproject, expense_type=expenses:12)` | يبقى |

## `visit_incomes`

| السؤال | العمود القديم | المكان الجديد | الحالة |
|---|---|---|---|
| نوع الدخل | `family_income.income_id` | `visit_incomes.income_type_id` | يبقى |
| قيمة الدخل | `family_income.income_amount` | `visit_incomes.amount` | يبقى |

## `visit_assets`

| السؤال | العمود القديم | المكان الجديد | الحالة |
|---|---|---|---|
| نوع الملك | `family_assets.asset_id` | `visit_assets.asset_type_id` | يبقى |
| نوع الملكية | `family_assets.hometype_id_asset` | `visit_assets.home_type_id` | يبقى |
| آجار | `family_assets.expenses_amount_6_asset` | `visit_assets.rent_cost` | يبقى |
| قسط | `family_assets.expenses_amount_12_asset` | `visit_assets.installment_cost` | يبقى |
| دخل الإيجار | `family_assets.income_4` | `visit_assets.rent_income` | يبقى |
| عدد الورثة | `family_assets.asset_heirs_number` | `visit_assets.heirs_count` | يبقى |
| العنوان | `family_assets.asset_address` | `visit_assets.address` | يبقى |
| خسارة في الحرب | `family_assets.isLoss` | `visit_assets.was_lost` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| سبب الخسارة | `family_assets.isLoss_note` | `visit_assets.loss_note` | يُزال من الزيارات الجديدة (البيانات القديمة للقراءة) |
| حالة الملك | `—` | `visit_assets.ownership_status` | جديد |
| سنة البيع | `—` | `visit_assets.sold_year` | جديد |

## `visit_vehicles`

| السؤال | العمود القديم | المكان الجديد | الحالة |
|---|---|---|---|
| نوع الملكية | `family_cars.asset_hometype_id` | `visit_vehicles.home_type_id` | يبقى |
| عمومي / خاص | `family_cars.asset_type` | `visit_vehicles.usage` | يبقى |
| سنة الصنع | `family_cars.asset_release` | `visit_vehicles.release_year` | يبقى |
| مصروف البنزين | `family_cars.expenses_amount_18` | `visit_vehicles.fuel_cost` | يبقى |

## `person_visit_records`

| السؤال | العمود القديم | المكان الجديد | الحالة |
|---|---|---|---|
| هل لديه أمراض | `person_visitdetails.hasdisease` | `person_visit_records.has_disease` | يبقى |
| هل لديه أدوية دورية مزمنة | `person_visitdetails.haschronic_medicine` | `person_visit_records.has_chronic_medicine` | يبقى |
| هل يتلقى علب أدوية | `person_visitdetails.haschronic_medicine_aid` | `person_visit_records.receives_medicine_aid` | يبقى |
| ما هي المستلزمات | `person_visitdetails.operation_name_1` | `person_visit_records.operation_supplies` | يبقى |
| ما هي العملية | `person_visitdetails.operation_name_2` | `person_visit_records.operation_name` | يبقى |
| هل لديه عمل | `person_visitdetails.haswork` | `person_visit_records.has_work` | يبقى |
| هل استفاد من مشاريع صغيرة | `person_visitdetails.hasmicroproject` | `person_visit_records.has_microproject` | يبقى |
| هل طالب | `person_visitdetails.isStudent` | `person_visit_records.is_student` | يبقى |
| ملاحظة الفرد | `person_visitdetails.person_note` | `person_visit_records.note` | يبقى |

## `person_visit_needs`

| السؤال | العمود القديم | المكان الجديد | الحالة |
|---|---|---|---|
| حاجة: غير ذلك | `person_visitdetails.needs/0` | `person_visit_needs (need_type=needs:0)` | يبقى |
| حاجة: حاجات اجتماعية (أنشطة نوادي) | `person_visitdetails.needs/1` | `person_visit_needs (need_type=needs:1)` | يبقى |
| حاجة: دورات تعليمية متخصصة | `person_visitdetails.needs/2` | `person_visit_needs (need_type=needs:2)` | يبقى |
| حاجة: ICDL | `person_visitdetails.needs/3` | `person_visit_needs (need_type=needs:3)` | يبقى |
| حاجة: English | `person_visitdetails.needs/4` | `person_visit_needs (need_type=needs:4)` | يبقى |
| حاجة: تدريب مهني | `person_visitdetails.needs/5` | `person_visit_needs (need_type=needs:5)` | يبقى |
| حاجة: أجهزة دراسية | `person_visitdetails.needs/6` | `person_visit_needs (need_type=needs:6)` | يبقى |
| حاجة: مكان ملائم للدراسة | `person_visitdetails.needs/7` | `person_visit_needs (need_type=needs:7)` | يبقى |
| حاجة: دورات لغات | `person_visitdetails.needs/8` | `person_visit_needs (need_type=needs:8)` | يبقى |
| حاجة: دعم مواهب | `person_visitdetails.needs/9` | `person_visit_needs (need_type=needs:9)` | يبقى |
| حاجة: دعم نفسي تخصصي | `person_visitdetails.needs/10` | `person_visit_needs (need_type=needs:10)` | يبقى |
| حاجة: لغات أخرى | `person_visitdetails.needs/11` | `person_visit_needs (need_type=needs:11)` | يبقى |
| حاجة: مساحة للإبداع | `person_visitdetails.needs/12` | `person_visit_needs (need_type=needs:12)` | يبقى |

## `person_visit_diseases`

| السؤال | العمود القديم | المكان الجديد | الحالة |
|---|---|---|---|
| المرض | `person_disease.disease_id` | `person_visit_diseases.disease_id` | يبقى |
| الدرجة (بسيطة/متوسطة/شديدة/كاملة) | `—` | `person_visit_diseases.severity` | جديد |
| متعافٍ | `—` | `person_visit_diseases.is_recovered` | جديد |

## `person_work_records`

| السؤال | العمود القديم | المكان الجديد | الحالة |
|---|---|---|---|
| العمل | `person_workexp.workexp_id` | `person_work_records.work_kind_id` | يبقى |
| الأجر الشهري | `person_workexp.workexpamount` | `person_work_records.monthly_wage` | يبقى |
| اسم المحل | `person_workexp.workname` | `person_work_records.business_name` | يبقى |
| الوصف | `person_workexp.workexpnote` | `person_work_records.note` | يبقى |

## `person_microproject_records`

| السؤال | العمود القديم | المكان الجديد | الحالة |
|---|---|---|---|
| سنة التمويل | `person_mp_aid.mp_fundyear` | `person_microproject_records.fund_year` | يبقى |

