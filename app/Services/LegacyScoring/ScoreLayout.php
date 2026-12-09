<?php

declare(strict_types=1);

namespace App\Services\LegacyScoring;

/**
 * How the desktop `tmarks` row (kept whole in legacy_family_scores.parts) is shown: sections in the desktop order, each row a label,
 * the source value columns and the mark column. Kinds: row, subtotal, total. Columns not listed here are still shown, under "other",
 * so an archived value is never hidden.
 */
final class ScoreLayout
{
    /** @var array<string, list<array{0: string, 1: list<string>, 2: ?string, 3?: string}>> */
    public const SECTIONS = [
        'visit' => [
            ['family_code', ['Family_Code'], null],
            ['visit_name', ['Visit_Name'], null],
            ['parish', ['Parish'], null],
            ['members', ['Num_of_Members'], null],
            ['legacy_ids', ['Family_ID', 'Visit_ID'], null],
        ],
        'health' => [
            ['diseases', ['Num_of_WithDesies'], 'WithDesies_Mark'],
            ['fatal_disability', ['Num_of_WithFatalorDisability'], 'WithFatalorDisability_Mark'],
            ['medical_aid', ['isMedical_Value', 'isMedical_Box'], 'Medical_Aid_Mark'],
            ['health_need', [], 'Helth_Max_Need_Mark', 'total'],
        ],
        'food' => [
            ['food_avg', ['Food_Avg'], 'Food_Avg_Mark'],
            ['food_basket', ['isFood_Basket', 'Food_Basket_Aidperiod'], 'Food_Basket_Mark'],
            ['meal', ['isMeal'], 'Meal_Mark'],
            ['food_need', [], 'Food_Need_Mark', 'total'],
        ],
        'work' => [
            ['workers', ['Num_of_Workers'], 'Workers_Mark'],
            ['work_type', [], 'WorkType_Avg_Mark'],
            ['work_need', [], 'Work_Need_Mark', 'total'],
        ],
        'education' => [
            ['educated', ['Num_of_Educated'], 'Educated_Mark'],
            ['students', ['Num_of_Students'], 'Students_Mark'],
            ['public_schools', ['Num_of_PuplicSchools'], 'PuplicSchools_Students_Mark'],
            ['private_schools', ['Num_of_PrivateSchools'], 'PrivateSchools_Students_Mark'],
            ['education_need', [], 'Education_Avg_Need_Mark', 'total'],
        ],
        'living' => [
            ['home_type', ['Home_Type', 'Num_of_Heirs'], 'Home_Type_Mark'],
            ['rooms', ['Num_of_Rooms'], 'Rooms_Mark'],
            ['home_avg', [], 'HomeType_Avg_Mark', 'subtotal'],
            ['refrigerator', ['Refrigerator'], 'Refrigerator_Mark'],
            ['washing_machine', ['Washing_Machine'], 'Washing_Machine_Mark'],
            ['oven', ['Oven'], 'Oven_Mark'],
            ['conditioning', ['Num_of_ConditioningDevices'], 'ConditioningDevices_Mark'],
            ['appliances_avg', [], 'ElectricalAppliences_Avg_Mark', 'subtotal'],
            ['beds', ['Beds'], 'Beds_Mark'],
            ['living_room', ['livingroom'], 'livingroom_Mark'],
            ['furniture_avg', [], 'Beds_livingroom_Avg_Mark', 'subtotal'],
            ['humidity', ['Humidity'], 'Humidity_Mark'],
            ['broken_windows', ['Broken_Windows'], 'Broken_Windows_Mark'],
            ['broken_walls', ['Broken_walls'], 'Broken_walls_Mark'],
            ['bad_electricity', ['Bad_Elec'], 'Bad_Elec_Mark'],
            ['bad_water', ['Bad_Water'], 'Bad_Water_Mark'],
            ['conditions_avg', [], 'LivingConditions_Avg_Mark', 'subtotal'],
            ['selling_appliances', ['isSelling_House_Appliances'], null],
            ['selling_main', ['isMain_House_Appliances'], 'Selling_Main_House_Appliances_Mark'],
            ['selling_unwanted', ['isUnwanted_House_Appliances'], 'Selling_Unwanted_House_Appliances_Mark'],
            ['selling_avg', [], 'SellingHouseAppliances_Avg_Mark', 'subtotal'],
            ['cars', ['Num_of_Cars'], 'Cars_Mark'],
            ['houses', ['Num_of_Houses'], 'Houses_Mark'],
            ['workplaces', ['Num_of_Workplaces'], 'Workplaces_Mark'],
            ['lands', ['Num_of_Lands'], 'Lands_Mark'],
            ['factories', ['Num_of_Factories'], 'Factories_Mark'],
            ['assets_avg', [], 'RealAssets_Avg_Mark', 'subtotal'],
            ['living_need', [], 'Living_Avg_Need_Mark', 'total'],
        ],
        'financial' => [
            ['income_expenses', ['Total_Income', 'Total_Expenses'], 'I/E_Mark'],
            ['saving', ['Saving'], 'Saving_Mark'],
            ['financial_need', [], 'Financial_Need_Mark', 'total'],
        ],
        'energy' => [
            ['solar', ['isSolar_Power'], 'Solar_Power_Mark'],
            ['battery', ['isBattery'], 'Battery_Mark'],
            ['amps', ['isAmps', 'Num_of_Amps'], 'Amps_Mark'],
            ['electricity', ['isElectricity'], 'Electricity_Mark'],
            ['energy_need', [], 'Energy_Avg_Need_Mark', 'total'],
        ],
        'family' => [
            ['lazy', ['Num_of_Lazy'], 'Lazy_Mark'],
            ['young', ['ReceiverAge', 'Husband/Wife_Age'], 'Young_Mark'],
        ],
        'final' => [
            ['final', [], 'Final_Mark', 'total'],
        ],
    ];
}
