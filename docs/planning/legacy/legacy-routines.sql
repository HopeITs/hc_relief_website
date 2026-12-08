/*!50003 CREATE*/ /*!50017 */ /*!50003 TRIGGER `trg_UpdateFamilyStatus` AFTER INSERT ON `family_livingwith` FOR EACH ROW BEGIN
    UPDATE family SET LivingWithFamily = 1 WHERE id = NEW.family_id1;
    UPDATE family SET LivingWithFamily = 1 WHERE id = NEW.family_id2;
END */;;

/*!50003 CREATE*/ /*!50017 */ /*!50003 TRIGGER `trg_UpdateFamilyStatus_Del` AFTER DELETE ON `family_livingwith` FOR EACH ROW BEGIN
    UPDATE family 
    SET LivingWithFamily = EXISTS(SELECT 1 FROM family_livingwith 
                                  WHERE family_id1 = OLD.family_id1 
                                  OR family_id2 = OLD.family_id1)
    WHERE id = OLD.family_id1;
    
    UPDATE family 
    SET LivingWithFamily = EXISTS(SELECT 1 FROM family_livingwith 
                                  WHERE family_id1 = OLD.family_id2 
                                  OR family_id2 = OLD.family_id2)
    WHERE id = OLD.family_id2;
END */;;

/*!50003 CREATE*/ /*!50017 */ /*!50003 TRIGGER `trg_person_family_before_family_change_deactivate_state` BEFORE UPDATE ON `person_family` FOR EACH ROW UPDATE person_state
SET current_state=0
WHERE person_id=OLD.person_id
  AND family_id=OLD.family_id
  AND current_state=1
  AND NOT(OLD.family_id <=> NEW.family_id) */;;

/*!50003 CREATE*/ /*!50017 */ /*!50003 TRIGGER `trg_person_family_before_delete_deactivate_state` BEFORE DELETE ON `person_family` FOR EACH ROW UPDATE person_state
SET current_state=0
WHERE person_id=OLD.person_id
  AND family_id=OLD.family_id
  AND current_state=1 */;;

/*!50003 CREATE*/ /*!50017 */ /*!50003 TRIGGER `trg_person_family_after_delete_refresh_count` AFTER DELETE ON `person_family` FOR EACH ROW INSERT INTO familymembersnumber(
    family_id,NumberOfBeneficiaries,NumberOfAllMembers,Note,date
)
SELECT OLD.family_id,
       (SELECT COUNT(DISTINCT pf.person_id)
        FROM person_family pf
        JOIN person_state ps
          ON ps.person_id=pf.person_id
         AND ps.family_id=pf.family_id
         AND ps.current_state=1
        JOIN personstate pst
          ON pst.id=ps.personstate_id
         AND LOWER(pst.type)=LOWER('Active')
        WHERE pf.family_id=OLD.family_id),
       (SELECT COUNT(*) FROM person_family pf
        WHERE pf.family_id=OLD.family_id),
       CONCAT('Auto refresh after person ',OLD.person_id,
              ' removed from family ',OLD.family_id),
       CURDATE() */;;

/*!50003 CREATE*/ /*!50017 */ /*!50003 TRIGGER `trg_UpdatePVD_HasMicroProject` AFTER INSERT ON `person_mp_aid` FOR EACH ROW BEGIN
    UPDATE person_visitdetails pvd
    JOIN family_visit fv ON pvd.family_visit_id = fv.id
    SET pvd.hasmicroproject = 1
    WHERE fv.id = NEW.visit_id 
      AND pvd.person_id = NEW.person_id;
END */;;

/*!50003 CREATE*/ /*!50017 */ /*!50003 TRIGGER `trg_UpdatePVD_HasMicroProject_Del` AFTER DELETE ON `person_mp_aid` FOR EACH ROW BEGIN
    UPDATE person_visitdetails pvd
    JOIN family_visit fv ON pvd.family_visit_id = fv.id
    SET pvd.hasmicroproject = EXISTS(
        SELECT 1 FROM person_mp_aid WHERE visit_id = OLD.visit_id
    )
    WHERE fv.id = OLD.visit_id;
END */;;

/*!50003 CREATE*/ /*!50017 */ /*!50003 TRIGGER `trg_person_state_ai_familymembersnumber` AFTER INSERT ON `person_state` FOR EACH ROW BEGIN

    IF COALESCE(@skip_familymembers_sync, 0) = 0 THEN
        CALL `sp_sync_familymembersnumber`(NEW.`family_id`);
    END IF;

END */;;

/*!50003 CREATE*/ /*!50017 */ /*!50003 TRIGGER `trg_person_state_au_familymembersnumber` AFTER UPDATE ON `person_state` FOR EACH ROW BEGIN

    IF COALESCE(@skip_familymembers_sync, 0) = 0 THEN

        IF
            NOT (OLD.`family_id` <=> NEW.`family_id`)
            OR NOT (OLD.`person_id` <=> NEW.`person_id`)
            OR NOT (OLD.`personstate_id` <=> NEW.`personstate_id`)
            OR NOT (OLD.`current_state` <=> NEW.`current_state`)
        THEN

            IF NOT (OLD.`family_id` <=> NEW.`family_id`) THEN

                CALL `sp_sync_familymembersnumber`(OLD.`family_id`);
                CALL `sp_sync_familymembersnumber`(NEW.`family_id`);

            ELSE

                CALL `sp_sync_familymembersnumber`(NEW.`family_id`);

            END IF;

        END IF;

    END IF;

END */;;

/*!50003 CREATE*/ /*!50017 */ /*!50003 TRIGGER `trg_person_state_ad_familymembersnumber` AFTER DELETE ON `person_state` FOR EACH ROW BEGIN

    IF COALESCE(@skip_familymembers_sync, 0) = 0 THEN
        CALL `sp_sync_familymembersnumber`(OLD.`family_id`);
    END IF;

END */;;

CREATE  PROCEDURE `Compare_Distributions`(IN `Distribution_ID` INT, IN `Donor_ID` INT, IN `Partner_ID` INT)
BEGIN
DROP TABLE IF EXISTS f3;

CREATE TABLE f3 (
    family_id VARCHAR(50),
    family_id_1 VARCHAR(50)
);
IF Partner_ID != 0 THEN
SET @insert_sql1 = CONCAT(
        'INSERT INTO f3 (family_id) ',
        'SELECT signature_list.family_id FROM signature_list ',
        'LEFT JOIN partner_distribution ON partner_distribution.id = signature_list.partner_distribution_id ',
        'LEFT JOIN partner_donor ON partner_donor.id = partner_distribution.partner_donor_id ',
        'WHERE partner_donor.partner_id = ', Partner_ID,
        ' AND partner_donor.donor_id = ', Donor_ID,
        ' AND partner_distribution.distribution_id = ', Distribution_ID,
        ' AND signature_list.family_id IS NOT NULL;'
    );

SET @insert_sql2 = CONCAT(
        'INSERT INTO f3 (family_id_1) ',
        'SELECT signature_list.family_id FROM signature_list ',
        'LEFT JOIN partner_distribution ON partner_distribution.id = signature_list.partner_distribution_id ',
        'LEFT JOIN partner_donor ON partner_donor.id = partner_distribution.partner_donor_id ',
        'WHERE partner_donor.partner_id = ', Partner_ID,
        ' AND partner_donor.donor_id = ', Donor_ID,
        ' AND partner_distribution.distribution_id = (SELECT distribution.id FROM distribution WHERE distribution.date = (SELECT MAX(date) FROM distribution WHERE date < (select date from distribution WHERE distribution.id = ', Distribution_ID,
')))',
        ' AND signature_list.family_id IS NOT NULL;'
    );
 ELSE
 SET @insert_sql1 = CONCAT(
        'INSERT INTO f3 (family_id) ',
        'SELECT signature_list.family_id FROM signature_list ',
        'LEFT JOIN partner_distribution ON partner_distribution.id = signature_list.partner_distribution_id ',
        'LEFT JOIN partner_donor ON partner_donor.id = partner_distribution.partner_donor_id ',
        ' WHERE partner_distribution.distribution_id = ', Distribution_ID,
        ' AND signature_list.family_id IS NOT NULL;'
    );

SET @insert_sql2 = CONCAT(
        'INSERT INTO f3 (family_id_1) ',
        'SELECT signature_list.family_id FROM signature_list ',
        'LEFT JOIN partner_distribution ON partner_distribution.id = signature_list.partner_distribution_id ',
        'LEFT JOIN partner_donor ON partner_donor.id = partner_distribution.partner_donor_id ',
        ' WHERE partner_distribution.distribution_id = (SELECT distribution.id FROM distribution WHERE distribution.date = (SELECT MAX(date) FROM distribution WHERE date < (select date from distribution WHERE distribution.id = ', Distribution_ID,
')))',
        ' AND signature_list.family_id IS NOT NULL;'
    );
 END IF;
PREPARE stmt FROM @insert_sql1;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
PREPARE stmt1 FROM @insert_sql2;
EXECUTE stmt1;
DEALLOCATE PREPARE stmt1;
    

  SELECT CONCAT (family.code , COALESCE(CONCAT(' - ',first_name,' ',father_name,' ',last_name), '')) as 'Family_ID'
FROM family
LEFT JOIN (
    SELECT 
        person_family.family_id,
        person.first_name,
    person.father_name,
    person.last_name,
        person_family.isReceiver
    FROM person_family
    LEFT JOIN person ON person.id = person_family.person_id
    WHERE person_family.isReceiver = 1
) AS pf ON pf.family_id = family.id
LEFT JOIN f3 ON f3.family_id = family.id
WHERE family.id IN (
    SELECT DISTINCT f3.family_id
    FROM f3
    WHERE f3.family_id IS NOT NULL
    AND f3.family_id NOT IN (SELECT family_id_1 FROM f3 WHERE family_id_1 IS NOT NULL)
)
GROUP BY family.code
HAVING COUNT(pf.isReceiver) > 0 OR MIN(pf.isReceiver) IS NULL;

 
  SELECT CONCAT (family.code , COALESCE(CONCAT(' - ', first_name,' ',father_name,' ',last_name), '')) as 'Family_ID_1'
FROM family
LEFT JOIN (
    SELECT 
        person_family.family_id,
        person.first_name,
    person.father_name,
    person.last_name,
        person_family.isReceiver
    FROM person_family
    LEFT JOIN person ON person.id = person_family.person_id
    WHERE person_family.isReceiver = 1
) AS pf ON pf.family_id = family.id
LEFT JOIN f3 ON f3.family_id_1 = family.id
WHERE family.id IN (
    SELECT DISTINCT f3.family_id_1
    FROM f3
    WHERE f3.family_id_1 IS NOT NULL
    AND f3.family_id_1 NOT IN (SELECT family_id FROM f3 WHERE family_id IS NOT NULL)
)
GROUP BY family.code
HAVING COUNT(pf.isReceiver) > 0 OR MIN(pf.isReceiver) IS NULL;

IF Partner_ID != 0 THEN
SELECT distribution.name as 'current_dist',distribution.date as 'date' , MONTHNAME(date) as 'month', partner_distribution.id as 'partner_distribution_id' 
FROM distribution 
LEFT JOIN partner_distribution on partner_distribution.distribution_id = distribution.id
WHERE distribution.id = Distribution_ID AND partner_distribution.partner_donor_id = (SELECT id from partner_donor
where partner_donor.partner_id =  Partner_ID 
and partner_donor.donor_id = Donor_ID);

SELECT distribution.id as 'id', distribution.name 'prev_dist', distribution.date as 'date', MONTHNAME(date) as 'month',partner_distribution.id as 'partner_distribution_id' 
FROM distribution 
LEFT JOIN partner_distribution on partner_distribution.distribution_id = distribution.id
WHERE distribution.date = (SELECT MAX(date) FROM distribution WHERE date < (select date from distribution WHERE distribution.id = Distribution_ID)) 
AND partner_distribution.partner_donor_id = (SELECT id from partner_donor 
where partner_donor.partner_id =  Partner_ID 
and partner_donor.donor_id = Donor_ID);
ELSE
SELECT distribution.name as 'current_dist' ,distribution.date as 'date' , MONTHNAME(date) as 'month'
FROM distribution 
WHERE distribution.id = Distribution_ID;
SELECT distribution.name as 'prev_dist',distribution.date as 'date' , MONTHNAME(date) as 'month'
FROM distribution 
WHERE distribution.date = (SELECT MAX(date) FROM distribution WHERE 
                           date < (select date from distribution WHERE distribution.id = Distribution_ID));
END IF;

SELECT f3.family_id as 'Family_ID' FROM f3 WHERE f3.family_id is not null;
SELECT f3.family_id_1 as 'Family_ID_1' FROM f3 WHERE f3.family_id_1 is not null;

END ;;

CREATE  PROCEDURE `duplicate_person`()
BEGIN

DROP TABLE IF EXISTS duplicate_person; 
DROP TABLE IF EXISTS duplicate_person1; 

SET @create_sql1 ='CREATE TABLE IF NOT EXISTS duplicate_person SELECT\r\n\tperson.old_id,\r\n    person.id,\r\n    person.first_name, COUNT(person.first_name),\r\n    person.last_name, COUNT(person.last_name),\r\n    person.national_Number,  COUNT(person.national_Number)\r\nFROM\r\n    person\r\nGROUP BY \r\n    person.first_name , \r\n    person.national_Number\r\n    HAVING COUNT(person.first_name) > 1\r\n AND COUNT(person.national_Number) > 1';

PREPARE stmt FROM @create_sql1;
EXECUTE stmt;

SELECT person_family.family_id , person.id , concat(person.first_name,' ',person.father_name,' ' ,person.last_name), person.national_Number,
person_family.relation_id
from person
LEFT JOIN person_family on person_family.person_id = person.id
left JOIN duplicate_person 
on duplicate_person.first_name = person.first_name
where duplicate_person.last_name = person.last_name
ORDER BY concat(person.first_name,' ',person.father_name,' ' ,person.last_name);
END ;;

CREATE  PROCEDURE `Empty_Database`()
BEGIN
 
DELETE FROM log;
 
DELETE FROM signature_list; 
DELETE FROM partner_distribution;
DELETE FROM partner_distribution_date;
DELETE FROM distribution;
 
DELETE FROM person_state;  
DELETE FROM person_disease;
DELETE FROM person_mp_aid;
DELETE FROM person_workexp;
DELETE FROM person_visitdetails;
DELETE FROM person_family; 
 
DELETE FROM familymembersnumber;
DELETE FROM family_assets;
DELETE FROM family_cars;
DELETE FROM family_income;
DELETE FROM family_livingwith;
DELETE FROM family_partner; 
DELETE FROM family_visitdetails;
DELETE FROM family_visit;
 
DELETE FROM segmentsgroup;
DELETE FROM segmentsgroup_details;


DELETE FROM visitor; 
DELETE FROM partner;
DELETE FROM person;
DELETE FROM family;

END ;;

CREATE  PROCEDURE `Families_Report`(IN `Distribution_ID` INT, IN `Donor_ID` INT, IN `Partner_ID` INT)
BEGIN

DROP TABLE IF EXISTS f1;
DROP TABLE IF EXISTS f2;

SET @create_sql1 = 'CREATE TABLE IF NOT EXISTS f1 
select f1.family_id as family_id , person.id as person_id, person.sex_id as sex, Year(CURRENT_DATE)-Year(person.DOB) as Age
from ( SELECT signature_list.family_id FROM signature_list
LEFT JOIN partner_distribution on partner_distribution.id = signature_list.partner_distribution_id
LEFT JOIN partner_donor on partner_donor.id = partner_distribution.partner_donor_id
where partner_donor.partner_id = Partner_ID and partner_donor.donor_id = Donor_ID and RecievedMoney = 1 and partner_distribution.distribution_id = Distribution_ID and signature_list.family_id is not null) as f1
LEFT JOIN person_family on f1.family_id = person_family.family_id
left join person on person.id = person_family.person_id 
where person_family.family_id = f1.family_id;' ;
SET @create_sql2 = 'CREATE TABLE IF NOT EXISTS f2 
select f2.family_id as family_id , person.id as person_id, person.sex_id as sex, Year(CURRENT_DATE)-Year(person.DOB) as Age
from ( SELECT signature_list.family_id FROM signature_list
LEFT JOIN partner_distribution on partner_distribution.id = signature_list.partner_distribution_id
LEFT JOIN partner_donor on partner_donor.id = partner_distribution.partner_donor_id
where partner_donor.partner_id = Partner_ID and partner_donor.donor_id = Donor_ID and RecievedMoney = 0 and partner_distribution.distribution_id = Distribution_ID and signature_list.family_id is not null) as f2
LEFT JOIN person_family on f2.family_id = person_family.family_id
left join person on person.id = person_family.person_id 
where person_family.family_id = f2.family_id;' ;
PREPARE stmt FROM @create_sql1;
EXECUTE stmt;
PREPARE stmt1 FROM @create_sql2;
EXECUTE stmt1;
SELECT * from f1;
SELECT * from f2;
END ;;

CREATE  PROCEDURE `family_m20`(IN `Family_ID` INT, IN `FamilyVisit_ID` INT, IN `VisitName` VARCHAR(255))
BEGIN

DROP TABLE IF EXISTS t20; 

SET @sql0 = NULL;

SET @where1 = ' where `family_visit`.`visittype_id` = 3 '; 
SET @groupby1 = ' GROUP BY `family_visit`.`id`; ';
if (Family_ID <> -1 and Family_ID <> '' ) THEN
     SET @where1 = CONCAT(@where1, ' and family_visit.family_id = ' , Family_ID );
     END IF;
if (FamilyVisit_ID <> -1 and FamilyVisit_ID <> '' ) THEN
     SET @where1 = CONCAT(@where1, ' and family_visit.id = ' , FamilyVisit_ID );
     END IF;
if (VisitName <> '' ) THEN
     SET @where1 = CONCAT(@where1, ' and family_visit.visit_name LIKE ''' , VisitName , '%''');
     END IF;
 
SET @sql0 = 'CREATE TABLE IF NOT EXISTS t20
 select `person_family`.`family_id` AS `family_id`
,person_family.person_id as `person_id`
,family_visit.id as `visit_id`
,family_visit.visit_name as `visit_name`
,ifnull(
	round(
		(`workexp`.`Needs` + 
			(case when (`workposition`.`name` = ''عامل'') then 1.66 
				  when (`workposition`.`name` = ''صاحب العمل'') then (-(1) * 1.66) 
				  when (`workposition`.`name` = ''صاحب عمل حر'') then 0 
				  when (`workposition`.`name` = ''شريك'') then (-(1) * 1.66) 
				  when (`workposition`.`name` = ''مصانعة'') then (-(1) * 1.66) 
				  when (`workposition`.`name` = ''متطوع'') then (-(1) * 4.99) 
				  else 0 end
			)
		),2
	)
,0) AS `Person_Work_Need_level`  
from `person_workexp` 
	left join `person` on `person_workexp`.`person_id` = `person`.`id`
	left join `workexp` on `person_workexp`.`workexp_id` = `workexp`.`id`
	left join `workposition` on `workposition`.`id` = `person_workexp`.`workposition_id`
	left join `person_family` on `person_family`.`person_id` = `person`.`id`
	left join `family_visit` on family_visit.id = person_workexp.visit_id
 ';  
Set @sql0 = CONCAT(@sql0,@where1);

prepare stmt from @sql0;
execute stmt;

SET @sql0 = NULL;
 
END ;;

CREATE  PROCEDURE `family_m21`(IN `Family_ID` INT, IN `FamilyVisit_ID` INT, IN `VisitName` VARCHAR(255))
BEGIN

DROP TABLE IF EXISTS t21; 
SET @sql1 = NULL;

SET @where1 = ' where `family_visit`.`visittype_id` = 3 '; 
SET @groupby1 = ' GROUP BY `family_visit`.`id`; ';
if (Family_ID <> -1 and Family_ID <> '' ) THEN
     SET @where1 = CONCAT(@where1, ' and family_visit.family_id = ' , Family_ID );
     END IF;
if (FamilyVisit_ID <> -1 and FamilyVisit_ID <> '' ) THEN
     SET @where1 = CONCAT(@where1, ' and family_visit.id = ' , FamilyVisit_ID );
     END IF;
if (VisitName <> '' ) THEN
     SET @where1 = CONCAT(@where1, ' and family_visit.visit_name LIKE ''' , VisitName , '%''');
     END IF;
 
 
SET @sql1 = ' CREATE TABLE IF NOT EXISTS t21
 select `family`.`id` AS `Family_ID`
,ifnull(`family`.`code`,'' '') AS `Family_Code`
,ifnull(`parish`.`name`,'' '') AS `Parish`

,`family_visit`.`id` AS `Visit_ID`
,`family_visit`.`visit_name` AS `Visit_Name`

,(select 
	count(p.`id`) 
	from `person` p
	left join `person_family` on person_family.`person_id` = p.`id`
	left join person_state on person_state.person_id = person_family.`person_id`
	left join personstate on person_state.personstate_id = personstate.id
	
	where person_family.`family_id` = `family`.`id`
	and person_state.current_state = 1 and personstate.type like ''Active'' 
	
) AS `Num_of_Members`

,(select 
	count(p.`id`) 
	from `person` p
	left join `person_family` on person_family.`person_id` = p.`id` 
	left join `person_visitdetails` on person_visitdetails.`person_id` = p.`id`  
	left join person_state on person_state.person_id = person_family.`person_id`
	left join personstate on person_state.personstate_id = personstate.id
	
	where person_visitdetails.`hasdisease` = 1 
	and person_visitdetails.`family_visit_id` = family_visit.id
	and person_state.current_state = 1 and personstate.type like ''Active'' 
	
) AS `Num_of_WithDesies`
	
,(select 
	count(distinct `person_disease`.`person_id`) 
	from `person_disease` 
	left join `person` on `person`.`id` = `person_disease`.`person_id`  
	left join `disease` on `disease`.`id` = `person_disease`.`disease_id` 
	left join `person_family` on `person_family`.`person_id` = `person`.`id`  
	left join person_state on person_state.person_id = person_family.`person_id`
	left join personstate on person_state.personstate_id = personstate.id	
	
	where person_state.current_state = 1 and personstate.type like ''Active'' 
	and person_disease.`visit_id` = family_visit.id 
	and (`disease`.`isfatal` = 1 or `disease`.`isdisability` = 1)
) AS `Num_of_WithFatalorDisability`
	
,(select 
	(case 	when (sum(
					(case when (ifnull(`person_visitdetails`.`aidsource_21`,0) = 0) then 0 
					  else 1 end)
					) = 0) then 0 
			else 1 end) 
	from `person_visitdetails` 
	left join `person_family` on `person_family`.`person_id` = `person_visitdetails`.`person_id` 
	left join `person` on `person`.`id` = `person_visitdetails`.`person_id` 
    left join person_state on person_state.person_id = person_family.`person_id`
	left join personstate on person_state.personstate_id = personstate.id	
	
	where person_visitdetails.`family_visit_id` = family_visit.id
	and person_state.current_state = 1 and personstate.type like ''Active'' 
) AS `isMedical_Box`
	
,(select (case when (sum(
					(case when (ifnull(`person_visitdetails`.`aidsource_1`,0) = 0) then 0 
						else 1 end)) = 0) then 0 
			else 1 end) 
	from `person_visitdetails` 
	left join `person_family` on `person_family`.`person_id` = `person_visitdetails`.`person_id`
	left join `person` on `person`.`id` = `person_visitdetails`.`person_id` 
	left join person_state on person_state.person_id = person_family.`person_id`
	left join personstate on person_state.personstate_id = personstate.id	
	
	where person_visitdetails.`family_visit_id` = family_visit.id
	and person_state.current_state = 1 and personstate.type like ''Active'' 
) AS `isMedical_Value`

,(case `family_visitdetails`.`expenses_1` 	
		when 1 then ''Under average'' 
		when 2 then ''Average'' 
		when 3 then ''Over average'' 
		else '''' end
) AS `Food_Avg`

,(case when (ifnull(`family_visitdetails`.`aidsource_11`,0) = 0) then 0 else 1 end) AS `isFood_Basket`
,`foodbasketaidperiod`.`name_en` AS `Food_Basket_Aidperiod`
,(case when (ifnull(`family_visitdetails`.`aidsource_20`,0) = 0) then 0 else 1 end) AS `isMeal`

,(select 
	count(`person`.`id`) 
	from `person` 
	left join `person_family` on `person_family`.`person_id` = `person`.`id` 
	left join `person_visitdetails` on `person_visitdetails`.`person_id` = `person`.`id` 
	left join person_state on person_state.person_id = person_family.`person_id`
	left join personstate on person_state.personstate_id = personstate.id	
	
	where (
		((year(curdate()) - year(`person`.`DOB`)) >= 22)
	and (person_visitdetails.haswork = ''1'')
	and (person_visitdetails.family_visit_id = family_visit.id) 
	and (person_state.current_state = ''1'') 
	and (LOWER(personstate.type) = LOWER(''Active''))
	)
) AS `Num_of_Workers`
	
,(select 
	count(`person`.`id`) 
	from `person` 
	left join `person_family` on `person_family`.`person_id` = `person`.`id`
	left join person_state on person_state.person_id = person_family.`person_id`
	left join personstate on person_state.personstate_id = personstate.id	
	
	where `person_family`.`family_id` = `family`.`id`
	and `person`.`isEducated` = 1  
	and person_state.current_state = 1 and personstate.type like ''Active'' 
) AS `Num_of_Educated`
	
,(select 
	count(`person`.`id`) 
	from `person` 
	left join `person_family` on `person_family`.`person_id` = `person`.`id` 
	left join `person_visitdetails` on `person_visitdetails`.`person_id` = `person`.`id`
	left join person_state on person_state.person_id = person_family.`person_id`
	left join personstate on person_state.personstate_id = personstate.id	
	
	where `person_visitdetails`.`isStudent` = 1 
	and person_visitdetails.`family_visit_id` = family_visit.id
	and person_state.current_state = 1 and personstate.type like ''Active'' 

) AS `Num_of_Students`
	
,(select 
	count(`person`.`id`) 
	from `person` 
	left join `person_family` on `person_family`.`person_id` = `person`.`id` 
	left join `person_visitdetails` on `person_visitdetails`.`person_id` = `person`.`id` 
	left join person_state on person_state.person_id = person_family.`person_id`
	left join personstate on person_state.personstate_id = personstate.id	
	
	where person_visitdetails.`family_visit_id` = family_visit.id
	and person_state.current_state = 1 and personstate.type like ''Active'' 
	and `person_visitdetails`.`isStudent` = 1 
	and (`person`.`educationfield_id` = ''خاص'' or `person`.`educationfield_id_2` = ''خاص'')
) AS `Num_of_PrivateSchools`
	
,(select 
	count(`person`.`id`) 
	from `person` 
	left join `person_family` on `person_family`.`person_id` = `person`.`id` 
	left join `person_visitdetails` on `person_visitdetails`.`person_id` = `person`.`id`  
	left join person_state on person_state.person_id = person_family.`person_id`
	left join personstate on person_state.personstate_id = personstate.id	
	
	where person_visitdetails.`family_visit_id` = family_visit.id
	and person_state.current_state = 1 and personstate.type like ''Active'' 
	
	and `person_visitdetails`.`isStudent` = 1
	and ((`person`.`educationfield_id` = ''حكومي'') or (`person`.`educationfield_id_2` = ''حكومي'')) 
	and ((`person`.`educationfield_id` <> ''خاص'') or (`person`.`educationfield_id_2` <> ''خاص''))
) AS `Num_of_PuplicSchools`
	
,`hometype`.`name` AS `Home_Type`
,ifnull(`family_visitdetails`.`expenses_amount_6_12_home`,0) AS `Rent_Amount`
,ifnull(`rentperiod`.`name`, '''') AS `Rent_Period`
,ifnull(`family_visitdetails`.`heirs_number`,0) AS `Num_of_Heirs`
,ifnull(`family_visitdetails`.`rooms_number`,0) AS `Num_of_Rooms`
,(case `family_visitdetails`.`electricaldevices_1` 
	when 0 then ''Not available'' 
	when 1 then ''available'' 
	when 2 then ''invalid'' 
	else '' '' end) AS `Refrigerator`
	
,(case `family_visitdetails`.`electricaldevices_2` 
	when 0 then ''Not available'' 
	when 1 then ''available''
	when 2 then ''invalid''
	else '' '' end) AS `Washing_Machine`
	
,(case `family_visitdetails`.`electricaldevices_3` 
	when 0 then ''Not available'' 
	when 1 then ''available'' 
	when 2 then ''invalid'' 
	else '' '' end) AS `Oven`
	
,(`family_visitdetails`.`heating_cooling_devices/1` 
	+ `family_visitdetails`.`heating_cooling_devices/2`
	+ `family_visitdetails`.`heating_cooling_devices/3` 
	+ `family_visitdetails`.`heating_cooling_devices/4`
 ) AS `Num_of_ConditioningDevices`
	
,`beds`.`name` AS `Beds`
,`livingroom`.`name` AS `LivingRoom`
,`family_visitdetails`.`buildingcondition_1` AS `Humidity`
,`family_visitdetails`.`buildingcondition_2` AS `Broken_Windows`
,`family_visitdetails`.`buildingcondition_3` AS `Broken_walls`
,`family_visitdetails`.`buildingcondition_5` AS `Bad_Elec`
,`family_visitdetails`.`buildingcondition_8` AS `Bad_Water`

,(case `family_visitdetails`.`SellingFurniture` 
	when 1 then ''Yes'' 
	when 0 then ''No'' 
	else '''' end) AS `isSelling_House_Appliances`
	
,(case `family_visitdetails`.`SellingFurniture_type_id/1` 
	when 1 then ''Yes'' 
	when 0 then ''No'' 
	else '''' end) AS `isMain_House_Appliances`
	
,(case `family_visitdetails`.`SellingFurniture_type_id/2` 
	when 1 then ''Yes'' 
	when 0 then ''No'' 
	else '''' end) AS `isUnwanted_House_Appliances`
	
,(select 
	count(`family_cars`.`id`) 
	from `family_cars` 
	left join `hometype` on `hometype`.`id` = `family_cars`.`asset_hometype_id` 
	
	where family_cars.visit_id = family_visit.id
	and `hometype`.`name_en` = ''Owned''
	and `family_cars`.`loss_4` = ''0'' 
) AS `Num_of_Cars`
	
,((case when (`hometype`.`name_en` = ''Owned'') then 1 else 0 end) 
	+ (select 
			count(`family_assets`.`id`) 
			from `family_assets` 
			left join `asset` on `family_assets`.`asset_id` = `asset`.`id`  
			left join `hometype` on `hometype`.`id` = `family_assets`.`hometype_id_asset` 

			where family_assets.visit_id = family_visit.id 
			and `asset`.`name_en` = ''House'' 
			and `hometype`.`name_en` = ''Owned'' 
			and `family_assets`.`isLoss` = ''0''
		)
 ) AS `Num_of_Houses`
			
,(select 
	count(`family_assets`.`id`) 
	from `family_assets` 
	left join `asset` on `family_assets`.`asset_id` = `asset`.`id` 
	left join `hometype` on `hometype`.`id` = `family_assets`.`hometype_id_asset` 

	where family_assets.visit_id = family_visit.id
	and `asset`.`name_en` = ''Shop''
	and `hometype`.`name_en` = ''Owned''
	and `family_assets`.`isLoss` = ''0''
) AS `Num_of_Workplaces`
	
,(select 
	count(`family_assets`.`id`) 
	from `family_assets` 
	left join `asset` on `family_assets`.`asset_id` = `asset`.`id` 
	left join `hometype` on `hometype`.`id` = `family_assets`.`hometype_id_asset` 
 
	where family_assets.visit_id = family_visit.id
	and `asset`.`name_en` = ''Land''
	and `hometype`.`name_en` = ''Owned''
	and `family_assets`.`isLoss` = ''0''
) AS `Num_of_Lands`
	
,(select 
	count(`family_assets`.`id`) 
	from `family_assets` 
	left join `asset` on `family_assets`.`asset_id` = `asset`.`id`  
	left join `hometype` on `hometype`.`id` = `family_assets`.`hometype_id_asset`  
 
	where family_assets.visit_id = family_visit.id
	and `asset`.`name_en` = ''Factory'' 
	and `hometype`.`name_en` = ''Owned'' 
	and `family_assets`.`isLoss` = ''0''
) AS `Num_of_Factories`
	
,`family_visitdetails`.`expenses_17_home` AS `isSolar_Power`
,`family_visitdetails`.`expenses_16_home` AS `isBattery`
,`family_visitdetails`.`expenses_7_home` AS `isAmps`
,ifnull(`family_visitdetails`.`amper_number_7_home`,0) AS `Num_of_Amps`
,`family_visitdetails`.`isElectricity` AS `isElectricity`

,(select 
	count(`person`.`id`) 
	from `person` 
	left join `person_family` on `person_family`.`person_id` = `person`.`id` 
	left join `person_visitdetails` on `person_visitdetails`.`person_id` = `person`.`id` 
	left join person_state on person_state.person_id = person_family.`person_id`
	left join personstate on person_state.personstate_id = personstate.id	
	
	where ((year(curdate()) - year(`person`.`DOB`)) >= 20)
	and ((year(curdate()) - year(`person`.`DOB`)) <= 40) 
	and (`person`.`isEducated` = 1) 
	and (`person_visitdetails`.`haswork` = 0) 
	and (`person_visitdetails`.`hasdisease` = 0) 
	
	and person_visitdetails.`family_visit_id` = family_visit.id
	and person_state.current_state = 1 and personstate.type like ''Active'' 
) AS `Num_of_Lazy`
	
,ifnull(
	(select (year(curdate()) - year(`person`.`DOB`)) 
		from `person` 
		left join `person_family` on `person_family`.`person_id` = `person`.`id` 
		where `person_family`.`family_id` = `family`.`id`
		and `person_family`.`isReceiver` = 1
	),0) AS `ReceiverAge`
	
				
,ifnull(
	(select (year(curdate()) - year(`person`.`DOB`)) 
		from `person` 
		left join `person_family` on `person_family`.`person_id` = `person`.`id` 
		left join `relation` on `person_family`.`relation_id` = `relation`.`id` 
		left join `person_state` on `person_state`.`person_id` = `person`.`id` 
		left join `personstate` on `personstate`.`id` = `person_state`.`personstate_id` 
		where `person_family`.`family_id` = `family`.`id` 
		and `relation`.`name_en` = ''Husband / Wife'' 
		and `person_state`.`current_state` = 1 and personstate.type like ''Active'' 
		order by `person_family`.`id` desc limit 1 
	),0) AS `Husband/Wife_Age`
				
,ifnull(
	(select (case 	
			when isnull(sum((case 
							when (`workexp`.`Average` >= `person_workexp`.`workexpamount`) then `workexp`.`Average` 
							else `person_workexp`.`workexpamount` end))) then 0 
			else round(sum((case 
							when (`person_workexp`.`workexpamount` >= `workexp`.`Average`) then `person_workexp`.`workexpamount` 
							else (`workexp`.`Average` 
								* `workposition`.`multiplication_factor` 
								* `workplace`.`multiplication_factor` 
								* `experience`.`multiplication_factor`  
								* `workfor`.`multiplication_factor`) end)),0)
			end) 
		from `person` 
		left join `person_workexp` on `person_workexp`.`person_id` = `person`.`id`  
		left join `workexp` on `person_workexp`.`workexp_id` = `workexp`.`id` 
		left join `workposition` on `workposition`.`id` = `person_workexp`.`workposition_id` 
		left join `workplace` on `workplace`.`id` = `person_workexp`.`workplace_id`  
		left join `experience` on `experience`.`id` = `person_workexp`.`experience_id`  
		left join `workfor` on `workfor`.`id` = `person_workexp`.`workfor_id`  
		left join `person_family` on `person_family`.`person_id` = `person`.`id` 
		left join person_state on person_state.person_id = person_family.`person_id`
		left join personstate on person_state.personstate_id = personstate.id	
		
	
		where `workexp`.`id` is not null

		and person_workexp.`visit_id` = family_visit.id
		and person_state.current_state = 1 and personstate.type like ''Active''  
	)
,0) AS `Income_Work`
		
,ifnull(
	(select sum(`family_income`.`income_amount`) 
		from `family_income` 
		left join `income` on `family_income`.`income_id` = `income`.`id` 

		where family_income.visit_id = family_visit.id 
		and (`income`.`name_en` = ''Pension'' or `income`.`name_en` = ''Deceased wage'')
	)
,0) AS `Income_Retirement_Salary`
		
,ifnull(
	(select sum(`family_assets`.`income_4`) 
		from `family_assets` 
		left join `asset` on `family_assets`.`asset_id` = `asset`.`id`  
		left join `hometype` on `hometype`.`id` = `family_assets`.`hometype_id_asset`  
	 
		where family_assets.visit_id = family_visit.id 
		and (`asset`.`name_en` = ''House'') 
		and (`hometype`.`name_en` = ''Owned'') 
		and (`family_assets`.`isLoss` = ''0'')
	)
,0) AS `Income_Rented_House`
		
,ifnull(round(
		(case 	when (`financialrelationaidperiod`.`name_en` = ''Monthly'') then `family_visitdetails`.`aid_amount_30` 
				when (`financialrelationaidperiod`.`name_en` = ''Every two months'') then (`family_visitdetails`.`aid_amount_30` / 2) 
				when (`financialrelationaidperiod`.`name_en` = ''Every six months'') then (`family_visitdetails`.`aid_amount_30` / 6) 
				when (`financialrelationaidperiod`.`name_en` = ''once a year'') then (`family_visitdetails`.`aid_amount_30` / 12) 
				when (`financialrelationaidperiod`.`name_en` = ''Only for one time'') then 0 
				when (`financialrelationaidperiod`.`name_en` = ''Daily'') then (`family_visitdetails`.`aid_amount_30` * 30) 
				when (`financialrelationaidperiod`.`name_en` = ''Weekly'') then (`family_visitdetails`.`aid_amount_30` * 4) 
				else 0 end)
		,0)
,0) AS `Income_Financial_relation_Aid`
		
,ifnull(
	( select round(sum(
			(case when (`expensestype`.`name` = ''شهري'') then `person_visitdetails`.`expenses_amount_9` 
				  when (`expensestype`.`name` = ''سنوي'') then (`person_visitdetails`.`expenses_amount_9` / 12) 
				  end)
			),0) 
		from `person_visitdetails` 
		left join `expensestype` on `person_visitdetails`.`expensestype_9` = `expensestype`.`id` 
		left join `person` on `person`.`id` = `person_visitdetails`.`person_id` 
		left join `person_family` on `person_family`.`person_id` = `person`.`id`  
		left join person_state on person_state.person_id = person_family.`person_id`
		left join personstate on person_state.personstate_id = personstate.id	
		
	 

		where person_visitdetails.`family_visit_id` = family_visit.id
		and person_state.current_state = 1 and personstate.type like ''Active'' 
	)
,0) AS `Expenses_Medicine`
		
,ifnull(
	(select round(sum((case 
			when (`expensestype`.`name` = ''شهري'') then `person_visitdetails`.`expenses_amount_8` 
			when (`expensestype`.`name` = ''سنوي'') then (`person_visitdetails`.`expenses_amount_8` / 12) 
			end)),0) 
		from `person_visitdetails` 
		left join `expensestype` on `person_visitdetails`.`expensestype_8` = `expensestype`.`id`  
		left join `person` on `person`.`id` = `person_visitdetails`.`person_id`  
		left join `person_family` on `person_family`.`person_id` = `person`.`id`  
		left join person_state on person_state.person_id = person_family.`person_id`
		left join personstate on person_state.personstate_id = personstate.id	
		
	 

		where person_visitdetails.`family_visit_id` = family_visit.id
		and person_state.current_state = 1 and personstate.type like ''Active'' 
	)
,0) AS `Expenses_Study_Fees`
		
,ifnull(
	(select round(sum((case 
			when (`expensestype`.`name` = ''شهري'') then `person_visitdetails`.`expenses_amount_4` 
			when (`expensestype`.`name` = ''سنوي'') then (`person_visitdetails`.`expenses_amount_4` / 12) 
			end)),0) 
		from `person_visitdetails` 
		left join `expensestype` on `person_visitdetails`.`expensestype_4` = `expensestype`.`id` 
		left join `person` on `person`.`id` = `person_visitdetails`.`person_id`  
		left join `person_family` on `person_family`.`person_id` = `person`.`id`  
		left join person_state on person_state.person_id = person_family.`person_id`
		left join personstate on person_state.personstate_id = personstate.id	
		
	
		
		where person_visitdetails.`family_visit_id` = family_visit.id
		and person_state.current_state = 1 and personstate.type like ''Active'' 
	)
,0) AS `Expenses_Diapers`
		
,ifnull(
	(select round(sum((case 
			when (`expensestype`.`name` = ''شهري'') then `person_visitdetails`.`expenses_amount_5` 
			when (`expensestype`.`name` = ''سنوي'') then (`person_visitdetails`.`expenses_amount_5` / 12) 
			end)),0) 
		from `person_visitdetails` 
		left join `expensestype` on `person_visitdetails`.`expensestype_5` = `expensestype`.`id`  
		left join `person` on `person`.`id` = `person_visitdetails`.`person_id`  
		left join `person_family` on `person_family`.`person_id` = `person`.`id`  
		left join person_state on person_state.person_id = person_family.`person_id`
		left join personstate on person_state.personstate_id = personstate.id	
		
	

		where person_visitdetails.`family_visit_id` = family_visit.id
		and person_state.current_state = 1 and personstate.type like ''Active'' 
	)
,0) AS `Expenses_Milk`
		
,(( ifnull(`family_visitdetails`.`expenses_amount_7_home`,0) * ifnull(`family_visitdetails`.`amper_number_7_home`,0) ) * 4
) AS `Expenses_Amps`
	
,ifnull(
	(select sum(((`person_workexp`.`expensesAmperNumber_7` * 4) * 35000)) 
			from `person_workexp` 
			left join `person` on `person`.`id` = `person_workexp`.`person_id` 
			left join `person_family` on `person_family`.`person_id` = `person`.`id`
			left join person_state on person_state.person_id = person_family.`person_id`
			left join personstate on person_state.personstate_id = personstate.id	
			
		
			where person_workexp.`visit_id` = family_visit.id 
			and person_state.current_state = 1 and personstate.type like ''Active'' 
	)
,0) AS `Expenses_Work_Amps`
			
,ifnull(`family_visitdetails`.`expenses_amount_2_home`,0) AS `Expenses_Family_Transportation`

,ifnull(
	(select round(sum((case 
			when (`expensestype`.`name` = ''شهري'') then `person_visitdetails`.`expenses_amount_2` 
			when (`expensestype`.`name` = ''سنوي'') then (`person_visitdetails`.`expenses_amount_2` / 12) 
			end)),0) 
		from `person_visitdetails` 
		left join `expensestype` on `person_visitdetails`.`expensestype_2` = `expensestype`.`id` 
		left join `person` on `person`.`id` = `person_visitdetails`.`person_id` 
		left join `person_family` on `person_family`.`person_id` = `person`.`id`
		left join person_state on person_state.person_id = person_family.`person_id`
		left join personstate on person_state.personstate_id = personstate.id	
	
	
		where person_visitdetails.`family_visit_id` = family_visit.id
		and person_state.current_state = 1 and personstate.type like ''Active'' 
	)
,0) AS `Expenses_Study_Transportion`
			
,ifnull(round((case 
			when (`homerentexpensestype`.`name` = ''شهري'') then `family_visitdetails`.`expenses_amount_6_12_home` 
			when (`homerentexpensestype`.`name` = ''سنوي'') then (`family_visitdetails`.`expenses_amount_6_12_home` / 12) 
			end)
				,0),0) AS `Expenses_House_Rent`
	
,ifnull(
	(select round(sum((case 
			when (`expensestype`.`name` = ''شهري'') then `person_workexp`.`expenses_amount_6` 
			when (`expensestype`.`name` = ''سنوي'') then (`person_workexp`.`expenses_amount_6` / 12) 
			end)),0) 
		from `person_workexp` 
		left join `person` on `person`.`id` = `person_workexp`.`person_id` 
		left join `expensestype` on `person_workexp`.`expensestype_6` = `expensestype`.`id` 
		left join `person_family` on `person_family`.`person_id` = `person`.`id`
		left join person_state on person_state.person_id = person_family.`person_id`
		left join personstate on person_state.personstate_id = personstate.id	
		
	
		where person_workexp.`visit_id` = family_visit.id
		and person_state.current_state = 1 and personstate.type like ''Active'' 
	)
,0) AS `Expenses_Work_Rent`
			
,ifnull(
	(select round(sum((case 
			when (`expensestype`.`name` = ''شهري'') then `person_workexp`.`expenses_amount_23` 
			when (`expensestype`.`name` = ''سنوي'') then (`person_workexp`.`expenses_amount_23` / 12) 
			end)),0) 
		from `person_workexp` 
		left join `person` on `person`.`id` = `person_workexp`.`person_id`  
		left join `expensestype` on `person_workexp`.`expensestype_23` = `expensestype`.`id`  
		left join `person_family` on `person_family`.`person_id` = `person`.`id`
		left join person_state on person_state.person_id = person_family.`person_id`
		left join personstate on person_state.personstate_id = personstate.id	
		
		where person_workexp.`visit_id` = family_visit.id
		and person_state.current_state = 1 and personstate.type like ''Active'' 
	)
,0) AS `Expenses_Work_Electricity`
			
,ifnull(
	(select round(sum((case 
			when (`expensestype`.`name` = ''شهري'') then `person_workexp`.`expenses_amount_17` 
			when (`expensestype`.`name` = ''سنوي'') then (`person_workexp`.`expenses_amount_17` / 12) 
			end)),0) 
		from `person_workexp` 
		left join `person` on `person`.`id` = `person_workexp`.`person_id` 
		left join `expensestype` on `person_workexp`.`expensestype_17` = `expensestype`.`id` 
		left join `person_family` on `person_family`.`person_id` = `person`.`id` 
		left join person_state on person_state.person_id = person_family.`person_id`
		left join personstate on person_state.personstate_id = personstate.id	
		
	 
		where person_workexp.`visit_id` = family_visit.id
		and person_state.current_state = 1 and personstate.type like ''Active'' 
	)
,0) AS `Expenses_Work_Solar`
			
,ifnull(
	(select round(sum((case 
			when (`expensestype`.`name` = ''شهري'') then `person_workexp`.`expenses_amount_15` 
			when (`expensestype`.`name` = ''سنوي'') then (`person_workexp`.`expenses_amount_15` / 12) 
			end)),0) 
		from `person_workexp` 
		left join `person` on `person`.`id` = `person_workexp`.`person_id` 
		left join `expensestype` on `person_workexp`.`expensestype_15` = `expensestype`.`id` 
		left join `person_family` on `person_family`.`person_id` = `person`.`id`  
		left join person_state on person_state.person_id = person_family.`person_id`
		left join personstate on person_state.personstate_id = personstate.id	
		
	
		where person_workexp.`visit_id` = family_visit.id
		and person_state.current_state = 1 and personstate.type like ''Active'' 
	)
,0) AS `Expenses_Work_Gen`
			
,ifnull(
	(select round(sum((case 
			when (`expensestype`.`name` = ''شهري'') then `person_workexp`.`expenses_amount_16` 
			when (`expensestype`.`name` = ''سنوي'') then (`person_workexp`.`expenses_amount_16` / 12) 
			end)),0) 
		from `person_workexp` 
		left join `person` on `person`.`id` = `person_workexp`.`person_id` 
		left join `expensestype` on `person_workexp`.`expensestype_16` = `expensestype`.`id`  
		left join `person_family` on `person_family`.`person_id` = `person`.`id`  
		left join person_state on person_state.person_id = person_family.`person_id`
		left join personstate on person_state.personstate_id = personstate.id	
		
	

		where person_workexp.`visit_id` = family_visit.id
		and person_state.current_state = 1 and personstate.type like ''Active'' 		
	)
,0) AS `Expenses_Work_Bat`
			
,ifnull(
	(select round(sum((case 
			when (`expensestype`.`name` = ''شهري'') then `family_cars`.`expenses_amount_18` 
			when (`expensestype`.`name` = ''سنوي'') then (`family_cars`.`expenses_amount_18` / 12) 
			end)),0) 
		from `family_cars` 
		left join `hometype` on `hometype`.`id` = `family_cars`.`asset_hometype_id` 
		left join `expensestype` on `family_cars`.`expensestype_18` = `expensestype`.`id`  
		

		where `hometype`.`name_en` = ''Owned'' 
		and `family_cars`.`loss_4` = ''0''
		and family_cars.visit_id = family_visit.id
	)
,0) AS `Expenses_Car_Fule`
				
,ifnull(`family_visitdetails`.`expenses_amount_20`,0) AS `Expenses_Cleaning_Materials`
,ifnull(`family_visitdetails`.`expenses_amount_3`,0) AS `Expenses_Phone`
,ifnull(`family_visitdetails`.`expenses_amount_19`,0) AS `Expenses_Water`
,ifnull(`family_visitdetails`.`expenses_amount_21`,0) AS `Expenses_Smoking`
,ifnull(`family_visitdetails`.`expenses_amount_22`,0) AS `Expenses_Pets`
,ifnull(`family_visitdetails`.`expenses_amount_10`,0) AS `Expenses_Other`

,ifnull(round((case `family_visitdetails`.`expenses_1` 
			when 1 then (case 
							(select count(`person`.`id`) 
								from `person` 
								left join `person_family` on `person_family`.`person_id` = `person`.`id` 
								left join person_state on person_state.person_id = person_family.`person_id`
								left join personstate on person_state.personstate_id = personstate.id	
								
								where `person_family`.`family_id` = `family`.`id` 
								and person_state.current_state = 1 and personstate.type like ''Active'' 
							) 
						when 0 then 0 
						when 1 then (200000 * 0.066) 
						when 2 then (200000 * 0.066) 
						when 3 then (400000 * 0.066) 
						when 4 then (400000 * 0.066) 
						when 5 then (600000 * 0.066) 
						when 6 then (600000 * 0.066) 
						else (800000 * 0.066) 
						end) 
			when 2 then (case 
							(select count(`person`.`id`) 
								from `person` 
								left join `person_family` on `person_family`.`person_id` = `person`.`id` 
								left join person_state on person_state.person_id = person_family.`person_id`
								left join personstate on person_state.personstate_id = personstate.id	
								
								where `person_family`.`family_id` = `family`.`id` 
								and person_state.current_state = 1 and personstate.type like ''Active'' 
							)
						when 0 then 0 
						when 1 then 200000 
						when 2 then 200000 
						when 3 then 400000 
						when 4 then 400000 
						when 5 then 600000 
						when 6 then 600000 
						else 800000 
						end) 
			when 3 then (case 
							(select count(`person`.`id`) 
								from `person` 
								left join `person_family` on `person_family`.`person_id` = `person`.`id` 
								left join person_state on person_state.person_id = person_family.`person_id`
								left join personstate on person_state.personstate_id = personstate.id	
								
								where `person_family`.`family_id` = `family`.`id` 
								and person_state.current_state = 1 and personstate.type like ''Active'' 
							) 
						when 0 then 0 
						when 1 then (200000 * 1.33) 
						when 2 then (200000 * 1.33) 
						when 3 then (400000 * 1.33) 
						when 4 then (400000 * 1.33) 
						when 5 then (600000 * 1.33)
						when 6 then (600000 * 1.33) 
						else (800000 * 1.33) 
						end) 
			else 0 
			end),0),0) AS `Expenses_Food`
			
,ifnull(round((case 
		when (`family_visitdetails`.`expenses_amount_11` <= 100000) then `family_visitdetails`.`expenses_amount_11` 
		when ((`family_visitdetails`.`expenses_amount_11` >= 100001) 
			or (`family_visitdetails`.`expenses_amount_11` <= 1000000)) then (`family_visitdetails`.`expenses_amount_11` / 12) 
		when ((`family_visitdetails`.`expenses_amount_11` >= 1000001) 
			or (`family_visitdetails`.`expenses_amount_11` <= 10000000)) then (`family_visitdetails`.`expenses_amount_11` / 24) 
		when (`family_visitdetails`.`expenses_amount_11` >= 10000001) then (`family_visitdetails`.`expenses_amount_11` / 48) 
		end)
		,0),0) AS `Expenses_Credits`
		
,(case `family_visitdetails`.`income_11` 
		when 1 then ''يوجد ويصرف'' 
		when 2 then ''يوجد ولا يصرف'' 
		when 3 then ''لا يوجد مدخرات'' 
		else '' '' end) AS `Saving` 
		
from `family_visit`
 left join `family_visitdetails` on `family_visitdetails`.`family_visit_id` = `family_visit`.`id`
 left join `family` on `family`.`id` = `family_visit`.`family_id`
 left join `parish` on `parish`.`id` = `family`.`parish_id`
 left join `hometype` on `family_visitdetails`.`hometype_id` = `hometype`.`id`
 left join `beds` on `beds`.`id` = `family_visitdetails`.`beds_id`
 left join `livingroom` on `livingroom`.`id` = `family_visitdetails`.`livingroom_id`
 left join `expensestype` `rentperiod` on `family_visitdetails`.`expensestype_6_12_home` = `rentperiod`.`id`
 left join `aidperiod` `foodbasketaidperiod` on `family_visitdetails`.`aidperiod_11` = `foodbasketaidperiod`.`id`
 left join `expensestype` `homerentexpensestype` on `family_visitdetails`.`expensestype_6_12_home` = `homerentexpensestype`.`id`
 left join `aidperiod` `financialrelationaidperiod` on `financialrelationaidperiod`.`id` = `family_visitdetails`.`aidperiod_30`

';

Set @sql1 = CONCAT(@sql1,@where1,@groupby1);

prepare stmt from @sql1;
execute stmt;

SET @sql1 = NULL;
 
END ;;

CREATE  PROCEDURE `family_m22`(IN `Family_ID` INT, IN `FamilyVisit_ID` INT, IN `VisitName` VARCHAR(255))
BEGIN

DROP TABLE IF EXISTS t22; 

SET @sql2 = NULL;

SET @where1 = ' where `family_visit`.`visittype_id` = 3 '; 
SET @groupby1 = ' GROUP BY `family_visit`.`id`; ';
if (Family_ID <> -1 and Family_ID <> '' ) THEN
     SET @where1 = CONCAT(@where1, ' and family_visit.family_id = ' , Family_ID );
     END IF;
if (FamilyVisit_ID <> -1 and FamilyVisit_ID <> '' ) THEN
     SET @where1 = CONCAT(@where1, ' and family_visit.id = ' , FamilyVisit_ID );
     END IF;
if (VisitName <> '' ) THEN
     SET @where1 = CONCAT(@where1, ' and family_visit.visit_name LIKE ''' , VisitName , '%''');
     END IF;
 
SET @sql2 = ' CREATE TABLE IF NOT EXISTS t22
  select `details`.`Family_ID` AS `Family_ID`
,`details`.`Visit_ID` AS `Visit_ID`
,`details`.`visit_name` AS `Visit_Name`
,(
	  `details`.`Income_Work` 
	+ `details`.`Income_Retirement_Salary` 
	+ `details`.`Income_Rented_House` 
	+ `details`.`Income_Financial_relation_Aid`
) AS `Total_Income`	
,(
	  `details`.`Expenses_Medicine` 
	+ `details`.`Expenses_Study_Fees` 
	+ `details`.`Expenses_Diapers` 
	+ `details`.`Expenses_Milk` 
	+ `details`.`Expenses_Amps` 
	+ `details`.`Expenses_Work_Amps` 
	+ `details`.`Expenses_Family_Transportation` 
	+ `details`.`Expenses_Study_Transportion` 
	+ `details`.`Expenses_House_Rent` 
	+ `details`.`Expenses_Work_Rent` 
	+ `details`.`Expenses_Work_Electricity`  
	+ `details`.`Expenses_Work_Solar` 
	+ `details`.`Expenses_Work_Gen` 
	+ `details`.`Expenses_Work_Bat` 
	+ `details`.`Expenses_Car_Fule`  
	+ `details`.`Expenses_Cleaning_Materials` 
	+ `details`.`Expenses_Phone` 
	+ `details`.`Expenses_Water` 
	+ `details`.`Expenses_Smoking` 
	+ `details`.`Expenses_Pets` 
	+ `details`.`Expenses_Other` 
	+ `details`.`Expenses_Food` 
	+ `details`.`Expenses_Credits`
) AS `Total_Expenses` 
from `t21` `details`
';

prepare stmt from @sql2;
execute stmt;

SET @sql2 = NULL;

END ;;

CREATE  PROCEDURE `family_m23`(IN `Family_ID` INT, IN `FamilyVisit_ID` INT, IN `VisitName` VARCHAR(255))
BEGIN

DROP TABLE IF EXISTS t23; 

SET @sql3 = NULL;

SET @where1 = ' where `family_visit`.`visittype_id` = 3 '; 
SET @groupby1 = ' GROUP BY `family_visit`.`id`; ';
if (Family_ID <> -1 and Family_ID <> '' ) THEN
     SET @where1 = CONCAT(@where1, ' and family_visit.family_id = ' , Family_ID );
     END IF;
if (FamilyVisit_ID <> -1 and FamilyVisit_ID <> '' ) THEN
     SET @where1 = CONCAT(@where1, ' and family_visit.id = ' , FamilyVisit_ID );
     END IF;
if (VisitName <> '' ) THEN
     SET @where1 = CONCAT(@where1, ' and family_visit.visit_name LIKE ''' , VisitName , '%''');
     END IF;
 
SET @sql3 = ' CREATE TABLE IF NOT EXISTS t23\r\n  select `details`.`Family_ID` AS `Family_ID`\r\n,`details`.`Family_Code` AS `Family_Code`\r\n,`details`.`Visit_ID` AS `Visit_ID`\r\n,`details`.`visit_name` AS `Visit_Name`\r\n,`details`.`Parish` AS `Parish`\r\n,`details`.`Num_of_WithDesies` AS `Num_of_WithDesies`\r\n\r\n,ifnull(\r\n\tround(\r\n\t\t(case when (`details`.`Num_of_WithDesies` = 0) then 0 \r\n\t\t\t  when (`details`.`Num_of_WithDesies` = 1) then 1.66 \r\n\t\t\t  when (`details`.`Num_of_WithDesies` = 2) then 3.33 \r\n\t\t\t  when (`details`.`Num_of_WithDesies` >= 3) then 4.99\r\n\t\t\t  end)\r\n\t\t,3)\r\n\t,0) AS `WithDesies_Mark`\r\n\t\r\n,`details`.`Num_of_WithFatalorDisability` AS `Num_of_WithFatalorDisability`\r\n\r\n,ifnull(\r\n\tround(\r\n\t\t(case when (`details`.`Num_of_WithFatalorDisability` = 0) then 0 \r\n\t\t      when (`details`.`Num_of_WithFatalorDisability` = 1) then 6.66 \r\n\t\t\t  when (`details`.`Num_of_WithFatalorDisability` = 2) then 8.33 \r\n\t\t\t  when (`details`.`Num_of_WithFatalorDisability` >= 3) then 9.99 \r\n\t\t\t  end)\r\n\t\t,3)\r\n\t,0) AS `WithFatalorDisability_Mark`\r\n\t\r\n,`details`.`isMedical_Value` AS `isMedical_Value`\r\n,`details`.`isMedical_Box` AS `isMedical_Box`\r\n\r\n,ifnull(\r\n\tround(\r\n\t\t(case when ((`details`.`isMedical_Value` + `details`.`isMedical_Box`) <> 0) then (-(1) * 1.66) \r\n\t\t\t  else 0 end)\r\n\t\t,3)\r\n\t,0) AS `Medical_Aid_Mark`\r\n\t\r\n,`details`.`Food_Avg` AS `Food_Avg`\r\n,ifnull(\r\n\tround(\r\n\t\t(case when (`details`.`Food_Avg` = ''Under average'') then 9.99 \r\n\t\t\t  when (`details`.`Food_Avg` = ''Average'') then 6.66 \r\n\t\t\t  when (`details`.`Food_Avg` = ''Over average'') then 3.33 end)\r\n\t\t,3)\r\n\t,0) AS `Food_Avg_Mark`\r\n\r\n,`details`.`Food_Basket_Aidperiod` AS `Food_Basket_Aidperiod`\r\n,`details`.`isFood_Basket` AS `isFood_Basket`\r\n,`details`.`isMeal` AS `isMeal`\r\n\r\n,((case when ((`details`.`Food_Basket_Aidperiod` = ''Monthly'') or (`details`.`Food_Basket_Aidperiod` = ''Every two months'')) then 1 \r\n\t\telse 0 \r\n\t\tend) \r\n\t* ifnull(\r\n\t\t\tround(\r\n\t\t\t\t(case when (`details`.`isFood_Basket` = 0) then 0 \r\n\t\t\t\t\t  when (`details`.`isFood_Basket` = 1) then (-(1) * 1.66) end)\r\n\t\t\t\t,3)\r\n\t\t\t,0)) AS `Food_Basket_Mark`\r\n\t\t\t\r\n,ifnull(round(\r\n\t(case when (`details`.`isMeal` = 0) then 0 \r\n\t\t  when (`details`.`isMeal` = 1) then (-(1) * 1.66) end)\r\n\t,3),0) AS `Meal_Mark`\r\n\t\r\n,`details`.`Num_of_Workers` AS `Num_of_Workers`\r\n,`details`.`Num_of_Members` AS `Num_of_Members`\r\n\r\n,ifnull(round(\r\n\t(case when (((`details`.`Num_of_Workers` / `details`.`Num_of_Members`) * 100) <= 25) then 6.66 \r\n\t\t  when ((((`details`.`Num_of_Workers` / `details`.`Num_of_Members`) * 100) > 25) \r\n\t\t\tand (((`details`.`Num_of_Workers` / `details`.`Num_of_Members`) * 100) <= 50)) then 3.33 \r\n\t\t  when (((`details`.`Num_of_Workers` / `details`.`Num_of_Members`) * 100) > 50) then 1.66 \r\n\t\t  end)\r\n\t,3),0) AS `Workers_Mark`\r\n\t\r\n,(select \r\n\tifnull(\r\n\t\tround(\r\n\t\t\tavg(`person_work_need_level`.`Person_Work_Need_level`)\r\n\t\t,4)\r\n\t,0) \r\n\tfrom t20 `person_work_need_level` \r\n\twhere (`person_work_need_level`.`family_id` = `details`.`Family_ID`)) AS `WorkType_Avg_Mark`\r\n\t\r\n,`details`.`Num_of_Educated` AS `Num_of_Educated`\r\n,ifnull(\r\n\tround(\r\n\t\t(case when (((`details`.`Num_of_Educated` / `details`.`Num_of_Members`) * 100) <= 25) then 9.99 \r\n\t\t\t  when ((((`details`.`Num_of_Educated` / `details`.`Num_of_Members`) * 100) > 25) \r\n\t\t\t\tand (((`details`.`Num_of_Educated` / `details`.`Num_of_Members`) * 100) <= 50)) then 6.66 \r\n\t\t\t  when ((((`details`.`Num_of_Educated` / `details`.`Num_of_Members`) * 100) > 50) \r\n\t\t\t\tand (((`details`.`Num_of_Educated` / `details`.`Num_of_Members`) * 100) <= 75)) then 3.33 \r\n\t\t\t  when (((`details`.`Num_of_Educated` / `details`.`Num_of_Members`) * 100) > 75) then 1.66 end)\r\n\t\t,3)\r\n\t,0) AS `Educated_Mark`\r\n\r\n,`details`.`Num_of_Students` AS `Num_of_Students`\r\n,ifnull(round((case when (`details`.`Num_of_Students` = 0) then 0 \r\n\t\t\t\t\twhen (`details`.`Num_of_Students` = 1) then 4.99 \r\n\t\t\t\t\twhen (`details`.`Num_of_Students` = 2) then 8.33 \r\n\t\t\t\t\twhen (`details`.`Num_of_Students` >= 3) then 9.99 end)\r\n\t\t\t\t,3)\r\n\t\t\t,0) AS `Students_Mark`\r\n,`details`.`Num_of_PuplicSchools` AS `Num_of_PuplicSchools`\r\n\t\t\t\t\t\t\r\n,ifnull(round((case when (`details`.`Num_of_PuplicSchools` = 0) then 0 \r\n\t\t\t\t\twhen (`details`.`Num_of_PuplicSchools` = 1) then 4.99 \r\n\t\t\t\t\twhen (`details`.`Num_of_PuplicSchools` = 2) then 6.66 \r\n\t\t\t\t\twhen (`details`.`Num_of_PuplicSchools` >= 3) then 8.33 end)\r\n\t\t,3),0) AS `PuplicSchools_Students_Mark`\r\n\t\t\r\n,`details`.`Num_of_PrivateSchools` AS `Num_of_PrivateSchools`\r\n\r\n,ifnull(round((case when (`details`.`Num_of_PrivateSchools` = 0) then 0 \r\n\t\t\t\t\twhen (`details`.`Num_of_PrivateSchools` = 1) then (-(1) * 6.66) \r\n\t\t\t\t\twhen (`details`.`Num_of_PrivateSchools` = 2) then (-(1) * 8.33) \r\n\t\t\t\t\twhen (`details`.`Num_of_PrivateSchools` >= 3) then (-(1) * 9.99) end)\r\n\t\t,3),0) AS `PrivateSchools_Students_Mark`\r\n\t\t\r\n,`details`.`Home_Type` AS `Home_Type`\r\n,`details`.`Num_of_Heirs` AS `Num_of_Heirs`\r\n\r\n,ifnull(round((case when (`details`.`Home_Type` = ''ملك'') then 1.66 \r\n\t\t\t\t\twhen (`details`.`Home_Type` = ''قرض'') then 4.99 \r\n\t\t\t\t\twhen (`details`.`Home_Type` = ''آجار'') then 8.33 \r\n\t\t\t\t\twhen (`details`.`Home_Type` = ''آجار قديم'') then 3.33 \r\n\t\t\t\t\twhen (`details`.`Home_Type` = ''وقف كنسي فروغ'') then 1.66 \r\n\t\t\t\t\twhen (`details`.`Home_Type` = ''وقف كنسي آجار'') then 8.33 \r\n\t\t\t\t\twhen (`details`.`Home_Type` = ''ورثة'') then (case \r\n\t\t\t\t\t\t\t\t\t\t\t\t\twhen (`details`.`Num_of_Heirs` <= 1) then 0 \r\n\t\t\t\t\t\t\t\t\t\t\t\t\twhen ((`details`.`Num_of_Heirs` = 2) or (`details`.`Num_of_Heirs` = 3)) then 1.66 \r\n\t\t\t\t\t\t\t\t\t\t\t\t\twhen ((`details`.`Num_of_Heirs` = 4) or (`details`.`Num_of_Heirs` = 5)) then 3.33 \r\n\t\t\t\t\t\t\t\t\t\t\t\t\twhen (`details`.`Num_of_Heirs` > 5) then 4.99 \r\n\t\t\t\t\t\t\t\t\t\t\t\t\telse 0 end) \r\n\t\t\t\t\twhen (`details`.`Home_Type` = ''إعارة'') then 3.33 \r\n\t\t\t\t\twhen (`details`.`Home_Type` = ''دار عجزة'') then 9.99 \r\n\t\t\t\t\twhen (`details`.`Home_Type` = ''رهن عقاري'') then 6.66 \r\n\t\t\t\t\telse 0 end)\r\n\t\t,3),0) AS `Home_Type_Mark`\r\n,`details`.`Num_of_Rooms` AS `Num_of_Rooms`\r\n,ifnull(round((case when (`details`.`Num_of_Rooms` = 0) then 0 \r\n\t\t\t\t\twhen (`details`.`Num_of_Rooms` = 1) then 9.99 \r\n\t\t\t\t\twhen (`details`.`Num_of_Rooms` = 2) then 8.33 \r\n\t\t\t\t\twhen (`details`.`Num_of_Rooms` = 3) then 6.66 \r\n\t\t\t\t\twhen (`details`.`Num_of_Rooms` = 4) then 4.99 \r\n\t\t\t\t\twhen (`details`.`Num_of_Rooms` = 5) then 3.33 \r\n\t\t\t\t\twhen (`details`.`Num_of_Rooms` > 5) then 1.66 end)\r\n\t,3),0) AS `Rooms_Mark`\r\n\t\r\n,`details`.`Refrigerator` AS `Refrigerator`\r\n,ifnull(round((case when (`details`.`Refrigerator` = ''available'') then 1.66 \r\n\t\t\t\t\twhen (`details`.`Refrigerator` = ''Not available'') then 9.99 \r\n\t\t\t\t\twhen (`details`.`Refrigerator` = ''invalid'') then 3.33 end)\r\n\t,3),0) AS `Refrigerator_Mark`\r\n\r\n,`details`.`Washing_Machine` AS `Washing_Machine`\r\n,ifnull(round((case when (`details`.`Washing_Machine` = ''available'') then 1.66 \r\n\t\t\t\t\twhen (`details`.`Washing_Machine` = ''Not available'') then 9.99 \r\n\t\t\t\t\twhen (`details`.`Washing_Machine` = ''invalid'') then 3.33 end)\r\n\t,3),0) AS `Washing_Machine_Mark`\r\n\t\r\n,`details`.`Oven` AS `Oven`\r\n,ifnull(round((case when (`details`.`Oven` = ''available'') then 1.66 \r\n\t\t\t\t\twhen (`details`.`Oven` = ''Not available'') then 9.99 \r\n\t\t\t\t\twhen (`details`.`Oven` = ''invalid'') then 3.33 end)\r\n\t,3),0) AS `Oven_Mark`\r\n\t\r\n,`details`.`Num_of_ConditioningDevices` AS `Num_of_ConditioningDevices`\r\n,ifnull(round((case when (`details`.`Num_of_ConditioningDevices` = 0) then 9.99 \r\n\t\t\t\t\twhen (`details`.`Num_of_ConditioningDevices` = 1) then 6.66 \r\n\t\t\t\t\twhen (`details`.`Num_of_ConditioningDevices` = 2) then 4.99 \r\n\t\t\t\t\twhen (`details`.`Num_of_ConditioningDevices` = 3) then 3.33 \r\n\t\t\t\t\twhen (`details`.`Num_of_ConditioningDevices` >= 4) then 1.66 end)\r\n\t,3),0) AS `ConditioningDevices_Mark`\r\n\t\r\n,`details`.`Beds` AS `Beds`\r\n,ifnull(round((case when (`details`.`Beds` = ''عدد أسرة كافي'') then 1.66 \r\n\t\t\t\t\twhen (`details`.`Beds` = ''لا يوجد عدد أسرة كافي'') then 6.66 \r\n\t\t\t\t\twhen (`details`.`Beds` = ''لا يوجد أسرة على الإطلاق'') then 9.99 end)\r\n\t,3),0) AS `Beds_Mark`\r\n\t\r\n,`details`.`LivingRoom` AS `livingroom`\r\n,ifnull(round((case when (`details`.`LivingRoom` = ''يوجد غرفة معيشة'') then 1.66 \r\n\t\t\t\t\twhen (`details`.`LivingRoom` = ''لا يوجد غرفة معيشة - يجلسون على كراسي بلاستيك'') then 4.99 \r\n\t\t\t\t\twhen (`details`.`LivingRoom` = ''لا يوجد غرفة معيشة - يجلسون على الأرض'') then 9.99 \r\n\t\t\t\t\telse 0 end)\r\n\t,3),0) AS `livingroom_Mark`\r\n\t\t\t\t\t\r\n,`details`.`Humidity` AS `Humidity`\r\n,ifnull(round((case when (`details`.`Humidity` = ''لا يوجد'') then 1.66 \r\n\t\t\t\t\twhen (`details`.`Humidity` = ''وسط'') then 4.99 \r\n\t\t\t\t\twhen (`details`.`Humidity` = ''عالية'') then 9.99 \r\n\t\t\t\t\telse 0 end)\r\n\t,3),0) AS `Humidity_Mark`\r\n\t\r\n,`details`.`Broken_Windows` AS `Broken_Windows`\r\n,ifnull(round((case when (`details`.`Broken_Windows` = ''لا يوجد'') then 1.66 \r\n\t\t\t\t\twhen (`details`.`Broken_Windows` = ''وسط'') then 4.99 \r\n\t\t\t\t\twhen (`details`.`Broken_Windows` = ''عالية'') then 9.99 \r\n\t\t\t\t\telse 0 end),3),0) AS `Broken_Windows_Mark`\r\n\t\t\t\t\t\r\n,`details`.`Broken_walls` AS `Broken_walls`\r\n,ifnull(round((case when (`details`.`Broken_walls` = ''لا يوجد'') then 1.66 \r\n\t\t\t\t\twhen (`details`.`Broken_walls` = ''وسط'') then 4.99 \r\n\t\t\t\t\twhen (`details`.`Broken_walls` = ''عالية'') then 9.99 \r\n\t\t\t\t\telse 0 end)\r\n\t,3),0) AS `Broken_walls_Mark`\r\n\t\r\n,`details`.`Bad_Elec` AS `Bad_Elec`\r\n,ifnull(round((case when (`details`.`Bad_Elec` = ''سيئة'') then 9.99 \r\n\t\t\t\t\twhen (`details`.`Bad_Elec` = ''وسط'') then 4.99 \r\n\t\t\t\t\twhen (`details`.`Bad_Elec` = ''جيدة'') then 1.66 else 0 end)\r\n\t,3),0) AS `Bad_Elec_Mark`,`details`.`Bad_Water` AS `Bad_Water`\r\n\t\r\n,ifnull(round((case when (`details`.`Bad_Water` = ''سيئة'') then 9.99 \r\n\t\t\t\t\twhen (`details`.`Bad_Water` = ''وسط'') then 4.99 \r\n\t\t\t\t\twhen (`details`.`Bad_Water` = ''جيدة'') then 1.66 \r\n\t\t\t\t\telse 0 end)\r\n\t,3),0) AS `Bad_Water_Mark`\r\n\t\r\n,`details`.`isSelling_House_Appliances` AS `isSelling_House_Appliances`\r\n,`details`.`isMain_House_Appliances` AS `isMain_House_Appliances`\r\n,`details`.`isUnwanted_House_Appliances` AS `isUnwanted_House_Appliances`\r\n\r\n,ifnull(round((case when (`details`.`isSelling_House_Appliances` = ''No'') then 0 \r\n\t\t\t\t\twhen (`details`.`isSelling_House_Appliances` = ''Yes'') then (case \r\n\t\t\t\t\t\t\t\t\t\t\t\t\t\t\twhen (`details`.`isMain_House_Appliances` = ''Yes'') then 9.99 \r\n\t\t\t\t\t\t\t\t\t\t\t\t\t\t\telse 0 end) \r\n\t\t\t\t\tend)\r\n\t,3),0) AS `Selling_Main_House_Appliances_Mark`\r\n\t\r\n,ifnull(round((case when (`details`.`isSelling_House_Appliances` = ''No'') then 0 \r\n\t\t\t\t\twhen (`details`.`isSelling_House_Appliances` = ''Yes'') then (case \r\n\t\t\t\t\t\t\t\t\t\t\t\t\t\t\twhen (`details`.`isUnwanted_House_Appliances` = ''Yes'') then 4.99 \r\n\t\t\t\t\t\t\t\t\t\t\t\t\t\t\telse 0 end) \r\n\t\t\t\t\tend)\r\n\t,3),0) AS `Selling_Unwanted_House_Appliances_Mark`\r\n\t\r\n,`details`.`Num_of_Cars` AS `Num_of_Cars`\r\n,ifnull(round((case when (`details`.`Num_of_Cars` = 0) then 0 \r\n\t\t\t\t\twhen (`details`.`Num_of_Cars` = 1) then (-(1) * 1.66) \r\n\t\t\t\t\twhen (`details`.`Num_of_Cars` = 2) then (-(1) * 3.33) \r\n\t\t\t\t\twhen (`details`.`Num_of_Cars` >= 3) then (-(1) * 8.33) end)\r\n\t,3),0) AS `Cars_Mark`\r\n\t\r\n,`details`.`Num_of_Houses` AS `Num_of_Houses`\r\n,ifnull(round((case when (`details`.`Num_of_Houses` = 0) then 3.33 \r\n\t\t\t\t\twhen (`details`.`Num_of_Houses` = 1) then 0 \r\n\t\t\t\t\twhen (`details`.`Num_of_Houses` = 2) then (-(1) * 4.99) \r\n\t\t\t\t\twhen (`details`.`Num_of_Houses` >= 3) then (-(1) * 8.33) end)\r\n\t,3),0) AS `Houses_Mark`\r\n\t\r\n,`details`.`Num_of_Workplaces` AS `Num_of_Workplaces`\r\n,ifnull(round((case when (`details`.`Num_of_Workplaces` = 0) then 0 \r\n\t\t\t\t\twhen (`details`.`Num_of_Workplaces` = 1) then (-(1) * 1.66) \r\n\t\t\t\t\twhen (`details`.`Num_of_Workplaces` = 2) then (-(1) * 4.99) \r\n\t\t\t\t\twhen (`details`.`Num_of_Workplaces` >= 3) then (-(1) * 9.99) end)\r\n\t,3),0) AS `Workplaces_Mark`\r\n\t\r\n,`details`.`Num_of_Lands` AS `Num_of_Lands`\r\n,ifnull(round((case when (`details`.`Num_of_Lands` = 0) then 0 \r\n\t\t\t\t\twhen (`details`.`Num_of_Lands` = 1) then (-(1) * 4.99) \r\n\t\t\t\t\twhen (`details`.`Num_of_Lands` = 2) then (-(1) * 8.33) \r\n\t\t\t\t\twhen (`details`.`Num_of_Lands` >= 3) then (-(1) * 9.99) end)\r\n\t,3),0) AS `Lands_Mark`\r\n\t\r\n,`details`.`Num_of_Factories` AS `Num_of_Factories`\r\n,ifnull(round((case when (`details`.`Num_of_Factories` = 0) then 0 \r\n\t\t\t\t\twhen (`details`.`Num_of_Factories` = 1) then (-(1) * 6.66) \r\n\t\t\t\t\twhen (`details`.`Num_of_Factories` = 2) then (-(1) * 8.33) \r\n\t\t\t\t\twhen (`details`.`Num_of_Factories` >= 3) then (-(1) * 9.99) end)\t\t\t\t\r\n\t,3),0) AS `Factories_Mark`\r\n,`family_financial`.`Total_Income` AS `Total_Income`\r\n,`family_financial`.`Total_Expenses` AS `Total_Expenses`\r\n\r\n,ifnull(round((case when (`family_financial`.`Total_Income` > `family_financial`.`Total_Expenses`) then 1.66 \r\n\t\t\t\t\twhen (`family_financial`.`Total_Income` = `family_financial`.`Total_Expenses`) then 3.33 \r\n\t\t\t\t\telse (case \r\n\t\t\t\t\t\t\twhen (((`family_financial`.`Total_Income` / `family_financial`.`Total_Expenses`) * 100) > 80) then 4.99 \r\n\t\t\t\t\t\t\twhen ((((`family_financial`.`Total_Income` / `family_financial`.`Total_Expenses`) * 100) > 60) and (((`family_financial`.`Total_Income` / `family_financial`.`Total_Expenses`) * 100) <= 80)) then 6.66 \r\n\t\t\t\t\t\t\twhen ((((`family_financial`.`Total_Income` / `family_financial`.`Total_Expenses`) * 100) > 40) and (((`family_financial`.`Total_Income` / `family_financial`.`Total_Expenses`) * 100) <= 60)) then 8.33 \r\n\t\t\t\t\t\t\twhen ((((`family_financial`.`Total_Income` / `family_financial`.`Total_Expenses`) * 100) > 20) and (((`family_financial`.`Total_Income` / `family_financial`.`Total_Expenses`) * 100) <= 40)) then 9.99 \r\n\t\t\t\t\t\t\twhen (((`family_financial`.`Total_Income` / `family_financial`.`Total_Expenses`) * 100) <= 20) then 9.99 end) \r\n\t\t\t\tend)\r\n\t,3),0) AS `I/E_Mark`\r\n\r\n,`details`.`Saving` AS `Saving`\r\n,ifnull(round((case when (`details`.`Saving` = ''يوجد ويصرف'') then (-(1) * 1.66) \r\n\t\t\t\t\twhen (`details`.`Saving` = ''يوجد ولا يصرف'') then (-(1) * 4.99) \r\n\t\t\t\t\twhen (`details`.`Saving` = ''لا يوجد مدخرات'') then 0 else 0 end)\r\n\t,3),0) AS `Saving_Mark`\r\n\t\r\n,`details`.`isSolar_Power` AS `isSolar_Power`\r\n,ifnull(round((case when (`details`.`isSolar_Power` = 0) then 9.99 \r\n\t\t\t\t\twhen (`details`.`isSolar_Power` = 1) then 0 end)\r\n\t,3),0) AS `Solar_Power_Mark`\r\n\r\n,`details`.`isBattery` AS `isBattery`\r\n,ifnull(round((case when (`details`.`isBattery` = 0) then 9.99 \r\n\t\t\t\t\twhen (`details`.`isBattery` = 1) then 3.33 end)\r\n\t,3),0) AS `Battery_Mark`\r\n\t\r\n,`details`.`isAmps` AS `isAmps`\r\n,`details`.`Num_of_Amps` AS `Num_of_Amps`\r\n,ifnull(round(((case when (`details`.`isAmps` = 0) then 9.99 \r\n\t\t\t\t\t when (`details`.`isAmps` = 1) then 4.99 end) \r\n\t\t\t + (case when (`details`.`Num_of_Amps` > 2) then (-(1) * 1.66) \r\n\t\t\t\t\t else 0 end))\r\n\t,3),0) AS `Amps_Mark`\r\n\t\r\n,`details`.`isElectricity` AS `isElectricity`\r\n,ifnull(round((case when (`details`.`isElectricity` = 0) then 9.99 \r\n\t\t\t\t\twhen (`details`.`isElectricity` = 1) then 1.66 end)\r\n\t,3),0) AS `Electricity_Mark`\r\n\t\r\n,`details`.`Num_of_Lazy` AS `Num_of_Lazy`\r\n,ifnull(round(((`details`.`Num_of_Lazy` * -(1)) * 1.66),3),0) AS `Lazy_Mark`\r\n\r\n,`details`.`ReceiverAge` AS `ReceiverAge`\r\n,`details`.`Husband/Wife_Age` AS `Husband/Wife_Age`\r\n,ifnull(round((case \r\n\twhen ((`details`.`ReceiverAge` > 25) and (`details`.`ReceiverAge` < 40) \r\n\t\tand (`details`.`Husband/Wife_Age` > 25) and (`details`.`Husband/Wife_Age` < 40)) then (-(1) * 1.66) \r\n\twhen ((`details`.`ReceiverAge` > 25) and (`details`.`ReceiverAge` < 40) and (`details`.`Husband/Wife_Age` = 0)) then (-(1) * 1.66) \r\n\twhen ((`details`.`ReceiverAge` = 0) and (`details`.`Husband/Wife_Age` > 25) and (`details`.`Husband/Wife_Age` < 40)) then (-(1) * 1.66) \r\n\telse 0 end),3),0) AS `Young_Mark` \r\n\r\nfrom t21 `details` \r\nleft join t22 `family_financial` on `details`.`Visit_ID` = `family_financial`.`Visit_ID` \r\n';

prepare stmt from @sql3;
execute stmt;


SET @sql3 = NULL;

END ;;

CREATE  PROCEDURE `family_marks`(IN `Family_ID` INT, IN `FamilyVisit_ID` INT, IN `VisitName` VARCHAR(255))
BEGIN

SET SESSION wait_timeout = 999999;
DROP TABLE IF EXISTS t20; 
DROP TABLE IF EXISTS t21; 
DROP TABLE IF EXISTS t22; 
DROP TABLE IF EXISTS t23; 
DROP TABLE IF EXISTS tmarks; 

SET @sql0 = NULL;
SET @sql1 = NULL;
SET @sql2 = NULL;
SET @sql3 = NULL;
SET @sqlmarks = NULL;

SET @where1 = ' where `family_visit`.`visittype_id` = 3 '; 
SET @groupby1 = ' GROUP BY `family_visit`.`id`; ';
if (Family_ID <> -1 and Family_ID <> '' ) THEN
     SET @where1 = CONCAT(@where1, ' and family_visit.family_id = ' , Family_ID );
     END IF;
if (FamilyVisit_ID <> -1 and FamilyVisit_ID <> '' ) THEN
     SET @where1 = CONCAT(@where1, ' and family_visit.id = ' , FamilyVisit_ID );
     END IF;
if (VisitName <> '' ) THEN
     SET @where1 = CONCAT(@where1, ' and family_visit.visit_name LIKE ''' , VisitName , '%''');
     END IF;
 
SET @sql0 = 'CREATE TABLE IF NOT EXISTS t20
 select `person_family`.`family_id` AS `family_id`
,person_family.person_id as `person_id`
,family_visit.id as `visit_id`
,family_visit.visit_name as `visit_name`
,ifnull(
	round(
		(`workexp`.`Needs` + 
			(case when (`workposition`.`name` = ''عامل'') then 1.66 
				  when (`workposition`.`name` = ''صاحب العمل'') then (-(1) * 1.66) 
				  when (`workposition`.`name` = ''صاحب عمل حر'') then 0 
				  when (`workposition`.`name` = ''شريك'') then (-(1) * 1.66) 
				  when (`workposition`.`name` = ''مصانعة'') then (-(1) * 1.66) 
				  when (`workposition`.`name` = ''متطوع'') then (-(1) * 4.99) 
				  else 0 end
			)
		),2
	)
,0) AS `Person_Work_Need_level`  
from `person_workexp` 
	left join `person` on `person_workexp`.`person_id` = `person`.`id`
	left join `workexp` on `person_workexp`.`workexp_id` = `workexp`.`id`
	left join `workposition` on `workposition`.`id` = `person_workexp`.`workposition_id`
	left join `person_family` on `person_family`.`person_id` = `person`.`id`
	left join `family_visit` on family_visit.id = person_workexp.visit_id
 ';  
Set @sql0 = CONCAT(@sql0,@where1);
 
SET @sql1 = ' CREATE TABLE IF NOT EXISTS t21
 select `family`.`id` AS `Family_ID`
,ifnull(`family`.`code`,'' '') AS `Family_Code`
,ifnull(`parish`.`name`,'' '') AS `Parish`

,`family_visit`.`id` AS `Visit_ID`
,`family_visit`.`visit_name` AS `Visit_Name`

,(select 
	count(p.`id`) 
	from `person` p
	left join `person_family` on person_family.`person_id` = p.`id`
	left join person_state on person_state.person_id = person_family.`person_id`
	left join personstate on person_state.personstate_id = personstate.id
	
	where person_family.`family_id` = `family`.`id`
	and person_state.current_state = 1 and personstate.type like ''Active'' 
	
) AS `Num_of_Members`

,(select 
	count(p.`id`) 
	from `person` p
	left join `person_family` on person_family.`person_id` = p.`id` 
	left join `person_visitdetails` on person_visitdetails.`person_id` = p.`id`  
	left join person_state on person_state.person_id = person_family.`person_id`
	left join personstate on person_state.personstate_id = personstate.id
	
	where person_visitdetails.`hasdisease` = 1 
	and person_visitdetails.`family_visit_id` = family_visit.id
	and person_state.current_state = 1 and personstate.type like ''Active'' 
	
) AS `Num_of_WithDesies`
	
,(select 
	count(distinct `person_disease`.`person_id`) 
	from `person_disease` 
	left join `person` on `person`.`id` = `person_disease`.`person_id`  
	left join `disease` on `disease`.`id` = `person_disease`.`disease_id` 
	left join `person_family` on `person_family`.`person_id` = `person`.`id`  
	left join person_state on person_state.person_id = person_family.`person_id`
	left join personstate on person_state.personstate_id = personstate.id	
	
	where person_state.current_state = 1 and personstate.type like ''Active'' 
	and person_disease.`visit_id` = family_visit.id 
	and (`disease`.`isfatal` = 1 or `disease`.`isdisability` = 1)
) AS `Num_of_WithFatalorDisability`
	
,(select 
	(case 	when (sum(
					(case when (ifnull(`person_visitdetails`.`aidsource_21`,0) = 0) then 0 
					  else 1 end)
					) = 0) then 0 
			else 1 end) 
	from `person_visitdetails` 
	left join `person_family` on `person_family`.`person_id` = `person_visitdetails`.`person_id` 
	left join `person` on `person`.`id` = `person_visitdetails`.`person_id` 
    left join person_state on person_state.person_id = person_family.`person_id`
	left join personstate on person_state.personstate_id = personstate.id	
	
	where person_visitdetails.`family_visit_id` = family_visit.id
	and person_state.current_state = 1 and personstate.type like ''Active'' 
) AS `isMedical_Box`
	
,(select (case when (sum(
					(case when (ifnull(`person_visitdetails`.`aidsource_1`,0) = 0) then 0 
						else 1 end)) = 0) then 0 
			else 1 end) 
	from `person_visitdetails` 
	left join `person_family` on `person_family`.`person_id` = `person_visitdetails`.`person_id`
	left join `person` on `person`.`id` = `person_visitdetails`.`person_id` 
	left join person_state on person_state.person_id = person_family.`person_id`
	left join personstate on person_state.personstate_id = personstate.id	
	
	where person_visitdetails.`family_visit_id` = family_visit.id
	and person_state.current_state = 1 and personstate.type like ''Active'' 
) AS `isMedical_Value`

,(case `family_visitdetails`.`expenses_1` 	
		when 1 then ''Under average'' 
		when 2 then ''Average'' 
		when 3 then ''Over average'' 
		else '''' end
) AS `Food_Avg`

,(case when (ifnull(`family_visitdetails`.`aidsource_11`,0) = 0) then 0 else 1 end) AS `isFood_Basket`
,`foodbasketaidperiod`.`name_en` AS `Food_Basket_Aidperiod`
,(case when (ifnull(`family_visitdetails`.`aidsource_20`,0) = 0) then 0 else 1 end) AS `isMeal`

,(select 
	count(`person`.`id`) 
	from `person` 
	left join `person_family` on `person_family`.`person_id` = `person`.`id` 
	left join `person_visitdetails` on `person_visitdetails`.`person_id` = `person`.`id` 
	left join person_state on person_state.person_id = person_family.`person_id`
	left join personstate on person_state.personstate_id = personstate.id	
	
	where (
		((year(curdate()) - year(`person`.`DOB`)) >= 22)
	and (person_visitdetails.haswork = ''1'')
	and (person_visitdetails.family_visit_id = family_visit.id) 
	and (person_state.current_state = ''1'') 
	and (LOWER(personstate.type) = LOWER(''Active''))
	)
) AS `Num_of_Workers`
	
,(select 
	count(`person`.`id`) 
	from `person` 
	left join `person_family` on `person_family`.`person_id` = `person`.`id`
	left join person_state on person_state.person_id = person_family.`person_id`
	left join personstate on person_state.personstate_id = personstate.id	
	
	where `person_family`.`family_id` = `family`.`id`
	and `person`.`isEducated` = 1  
	and person_state.current_state = 1 and personstate.type like ''Active'' 
) AS `Num_of_Educated`
	
,(select 
	count(`person`.`id`) 
	from `person` 
	left join `person_family` on `person_family`.`person_id` = `person`.`id` 
	left join `person_visitdetails` on `person_visitdetails`.`person_id` = `person`.`id`
	left join person_state on person_state.person_id = person_family.`person_id`
	left join personstate on person_state.personstate_id = personstate.id	
	
	where `person_visitdetails`.`isStudent` = 1 
	and person_visitdetails.`family_visit_id` = family_visit.id
	and person_state.current_state = 1 and personstate.type like ''Active'' 

) AS `Num_of_Students`
	
,(select 
	count(`person`.`id`) 
	from `person` 
	left join `person_family` on `person_family`.`person_id` = `person`.`id` 
	left join `person_visitdetails` on `person_visitdetails`.`person_id` = `person`.`id` 
	left join person_state on person_state.person_id = person_family.`person_id`
	left join personstate on person_state.personstate_id = personstate.id	
	
	where person_visitdetails.`family_visit_id` = family_visit.id
	and person_state.current_state = 1 and personstate.type like ''Active'' 
	and `person_visitdetails`.`isStudent` = 1 
	and (`person`.`educationfield_id` = ''خاص'' or `person`.`educationfield_id_2` = ''خاص'')
) AS `Num_of_PrivateSchools`
	
,(select 
	count(`person`.`id`) 
	from `person` 
	left join `person_family` on `person_family`.`person_id` = `person`.`id` 
	left join `person_visitdetails` on `person_visitdetails`.`person_id` = `person`.`id`  
	left join person_state on person_state.person_id = person_family.`person_id`
	left join personstate on person_state.personstate_id = personstate.id	
	
	where person_visitdetails.`family_visit_id` = family_visit.id
	and person_state.current_state = 1 and personstate.type like ''Active'' 
	
	and `person_visitdetails`.`isStudent` = 1
	and ((`person`.`educationfield_id` = ''حكومي'') or (`person`.`educationfield_id_2` = ''حكومي'')) 
	and ((`person`.`educationfield_id` <> ''خاص'') or (`person`.`educationfield_id_2` <> ''خاص''))
) AS `Num_of_PuplicSchools`
	
,`hometype`.`name` AS `Home_Type`
,ifnull(`family_visitdetails`.`expenses_amount_6_12_home`,0) AS `Rent_Amount`
,ifnull(`rentperiod`.`name`, '''') AS `Rent_Period`
,ifnull(`family_visitdetails`.`heirs_number`,0) AS `Num_of_Heirs`
,ifnull(`family_visitdetails`.`rooms_number`,0) AS `Num_of_Rooms`
,(case `family_visitdetails`.`electricaldevices_1` 
	when 0 then ''Not available'' 
	when 1 then ''available'' 
	when 2 then ''invalid'' 
	else '' '' end) AS `Refrigerator`
	
,(case `family_visitdetails`.`electricaldevices_2` 
	when 0 then ''Not available'' 
	when 1 then ''available''
	when 2 then ''invalid''
	else '' '' end) AS `Washing_Machine`
	
,(case `family_visitdetails`.`electricaldevices_3` 
	when 0 then ''Not available'' 
	when 1 then ''available'' 
	when 2 then ''invalid'' 
	else '' '' end) AS `Oven`
	
,(`family_visitdetails`.`heating_cooling_devices/1` 
	+ `family_visitdetails`.`heating_cooling_devices/2`
	+ `family_visitdetails`.`heating_cooling_devices/3` 
	+ `family_visitdetails`.`heating_cooling_devices/4`
 ) AS `Num_of_ConditioningDevices`
	
,`beds`.`name` AS `Beds`
,`livingroom`.`name` AS `LivingRoom`
,`family_visitdetails`.`buildingcondition_1` AS `Humidity`
,`family_visitdetails`.`buildingcondition_2` AS `Broken_Windows`
,`family_visitdetails`.`buildingcondition_3` AS `Broken_walls`
,`family_visitdetails`.`buildingcondition_5` AS `Bad_Elec`
,`family_visitdetails`.`buildingcondition_8` AS `Bad_Water`

,(case `family_visitdetails`.`SellingFurniture` 
	when 1 then ''Yes'' 
	when 0 then ''No'' 
	else '''' end) AS `isSelling_House_Appliances`
	
,(case `family_visitdetails`.`SellingFurniture_type_id/1` 
	when 1 then ''Yes'' 
	when 0 then ''No'' 
	else '''' end) AS `isMain_House_Appliances`
	
,(case `family_visitdetails`.`SellingFurniture_type_id/2` 
	when 1 then ''Yes'' 
	when 0 then ''No'' 
	else '''' end) AS `isUnwanted_House_Appliances`
	
,(select 
	count(`family_cars`.`id`) 
	from `family_cars` 
	left join `hometype` on `hometype`.`id` = `family_cars`.`asset_hometype_id` 
	
	where family_cars.visit_id = family_visit.id
	and `hometype`.`name_en` = ''Owned''
	and `family_cars`.`loss_4` = ''0'' 
) AS `Num_of_Cars`
	
,((case when (`hometype`.`name_en` = ''Owned'') then 1 else 0 end) 
	+ (select 
			count(`family_assets`.`id`) 
			from `family_assets` 
			left join `asset` on `family_assets`.`asset_id` = `asset`.`id`  
			left join `hometype` on `hometype`.`id` = `family_assets`.`hometype_id_asset` 

			where family_assets.visit_id = family_visit.id 
			and `asset`.`name_en` = ''House'' 
			and `hometype`.`name_en` = ''Owned'' 
			and `family_assets`.`isLoss` = ''0''
		)
 ) AS `Num_of_Houses`
			
,(select 
	count(`family_assets`.`id`) 
	from `family_assets` 
	left join `asset` on `family_assets`.`asset_id` = `asset`.`id` 
	left join `hometype` on `hometype`.`id` = `family_assets`.`hometype_id_asset` 

	where family_assets.visit_id = family_visit.id
	and `asset`.`name_en` = ''Shop''
	and `hometype`.`name_en` = ''Owned''
	and `family_assets`.`isLoss` = ''0''
) AS `Num_of_Workplaces`
	
,(select 
	count(`family_assets`.`id`) 
	from `family_assets` 
	left join `asset` on `family_assets`.`asset_id` = `asset`.`id` 
	left join `hometype` on `hometype`.`id` = `family_assets`.`hometype_id_asset` 
 
	where family_assets.visit_id = family_visit.id
	and `asset`.`name_en` = ''Land''
	and `hometype`.`name_en` = ''Owned''
	and `family_assets`.`isLoss` = ''0''
) AS `Num_of_Lands`
	
,(select 
	count(`family_assets`.`id`) 
	from `family_assets` 
	left join `asset` on `family_assets`.`asset_id` = `asset`.`id`  
	left join `hometype` on `hometype`.`id` = `family_assets`.`hometype_id_asset`  
 
	where family_assets.visit_id = family_visit.id
	and `asset`.`name_en` = ''Factory'' 
	and `hometype`.`name_en` = ''Owned'' 
	and `family_assets`.`isLoss` = ''0''
) AS `Num_of_Factories`
	
,`family_visitdetails`.`expenses_17_home` AS `isSolar_Power`
,`family_visitdetails`.`expenses_16_home` AS `isBattery`
,`family_visitdetails`.`expenses_7_home` AS `isAmps`
,ifnull(`family_visitdetails`.`amper_number_7_home`,0) AS `Num_of_Amps`
,`family_visitdetails`.`isElectricity` AS `isElectricity`

,(select 
	count(`person`.`id`) 
	from `person` 
	left join `person_family` on `person_family`.`person_id` = `person`.`id` 
	left join `person_visitdetails` on `person_visitdetails`.`person_id` = `person`.`id` 
	left join person_state on person_state.person_id = person_family.`person_id`
	left join personstate on person_state.personstate_id = personstate.id	
	
	where ((year(curdate()) - year(`person`.`DOB`)) >= 20)
	and ((year(curdate()) - year(`person`.`DOB`)) <= 40) 
	and (`person`.`isEducated` = 1) 
	and (`person_visitdetails`.`haswork` = 0) 
	and (`person_visitdetails`.`hasdisease` = 0) 
	
	and person_visitdetails.`family_visit_id` = family_visit.id
	and person_state.current_state = 1 and personstate.type like ''Active'' 
) AS `Num_of_Lazy`
	
,ifnull(
	(select (year(curdate()) - year(`person`.`DOB`)) 
		from `person` 
		left join `person_family` on `person_family`.`person_id` = `person`.`id` 
		where `person_family`.`family_id` = `family`.`id`
		and `person_family`.`isReceiver` = 1
	),0) AS `ReceiverAge`
	
				
,ifnull(
	(select (year(curdate()) - year(`person`.`DOB`)) 
		from `person` 
		left join `person_family` on `person_family`.`person_id` = `person`.`id` 
		left join `relation` on `person_family`.`relation_id` = `relation`.`id` 
		left join `person_state` on `person_state`.`person_id` = `person`.`id` 
		left join `personstate` on `personstate`.`id` = `person_state`.`personstate_id` 
		where `person_family`.`family_id` = `family`.`id` 
		and `relation`.`name_en` = ''Husband / Wife'' 
		and `person_state`.`current_state` = 1 and personstate.type like ''Active'' 
		order by `person_family`.`id` desc limit 1 
	),0) AS `Husband/Wife_Age`
				
,ifnull(
	(select (case 	
			when isnull(sum((case 
							when (`workexp`.`Average` >= `person_workexp`.`workexpamount`) then `workexp`.`Average` 
							else `person_workexp`.`workexpamount` end))) then 0 
			else round(sum((case 
							when (`person_workexp`.`workexpamount` >= `workexp`.`Average`) then `person_workexp`.`workexpamount` 
							else (`workexp`.`Average` 
								* `workposition`.`multiplication_factor` 
								* `workplace`.`multiplication_factor` 
								* `experience`.`multiplication_factor`  
								* `workfor`.`multiplication_factor`) end)),0)
			end) 
		from `person` 
		left join `person_workexp` on `person_workexp`.`person_id` = `person`.`id`  
		left join `workexp` on `person_workexp`.`workexp_id` = `workexp`.`id` 
		left join `workposition` on `workposition`.`id` = `person_workexp`.`workposition_id` 
		left join `workplace` on `workplace`.`id` = `person_workexp`.`workplace_id`  
		left join `experience` on `experience`.`id` = `person_workexp`.`experience_id`  
		left join `workfor` on `workfor`.`id` = `person_workexp`.`workfor_id`  
		left join `person_family` on `person_family`.`person_id` = `person`.`id` 
		left join person_state on person_state.person_id = person_family.`person_id`
		left join personstate on person_state.personstate_id = personstate.id	
		
	
		where `workexp`.`id` is not null

		and person_workexp.`visit_id` = family_visit.id
		and person_state.current_state = 1 and personstate.type like ''Active''  
	)
,0) AS `Income_Work`
		
,ifnull(
	(select sum(`family_income`.`income_amount`) 
		from `family_income` 
		left join `income` on `family_income`.`income_id` = `income`.`id` 

		where family_income.visit_id = family_visit.id 
		and (`income`.`name_en` = ''Pension'' or `income`.`name_en` = ''Deceased wage'')
	)
,0) AS `Income_Retirement_Salary`
		
,ifnull(
	(select sum(`family_assets`.`income_4`) 
		from `family_assets` 
		left join `asset` on `family_assets`.`asset_id` = `asset`.`id`  
		left join `hometype` on `hometype`.`id` = `family_assets`.`hometype_id_asset`  
	 
		where family_assets.visit_id = family_visit.id 
		and (`asset`.`name_en` = ''House'') 
		and (`hometype`.`name_en` = ''Owned'') 
		and (`family_assets`.`isLoss` = ''0'')
	)
,0) AS `Income_Rented_House`
		
,ifnull(round(
		(case 	when (`financialrelationaidperiod`.`name_en` = ''Monthly'') then `family_visitdetails`.`aid_amount_30` 
				when (`financialrelationaidperiod`.`name_en` = ''Every two months'') then (`family_visitdetails`.`aid_amount_30` / 2) 
				when (`financialrelationaidperiod`.`name_en` = ''Every six months'') then (`family_visitdetails`.`aid_amount_30` / 6) 
				when (`financialrelationaidperiod`.`name_en` = ''once a year'') then (`family_visitdetails`.`aid_amount_30` / 12) 
				when (`financialrelationaidperiod`.`name_en` = ''Only for one time'') then 0 
				when (`financialrelationaidperiod`.`name_en` = ''Daily'') then (`family_visitdetails`.`aid_amount_30` * 30) 
				when (`financialrelationaidperiod`.`name_en` = ''Weekly'') then (`family_visitdetails`.`aid_amount_30` * 4) 
				else 0 end)
		,0)
,0) AS `Income_Financial_relation_Aid`
		
,ifnull(
	( select round(sum(
			(case when (`expensestype`.`name` = ''شهري'') then `person_visitdetails`.`expenses_amount_9` 
				  when (`expensestype`.`name` = ''سنوي'') then (`person_visitdetails`.`expenses_amount_9` / 12) 
				  end)
			),0) 
		from `person_visitdetails` 
		left join `expensestype` on `person_visitdetails`.`expensestype_9` = `expensestype`.`id` 
		left join `person` on `person`.`id` = `person_visitdetails`.`person_id` 
		left join `person_family` on `person_family`.`person_id` = `person`.`id`  
		left join person_state on person_state.person_id = person_family.`person_id`
		left join personstate on person_state.personstate_id = personstate.id	
		
	 

		where person_visitdetails.`family_visit_id` = family_visit.id
		and person_state.current_state = 1 and personstate.type like ''Active'' 
	)
,0) AS `Expenses_Medicine`
		
,ifnull(
	(select round(sum((case 
			when (`expensestype`.`name` = ''شهري'') then `person_visitdetails`.`expenses_amount_8` 
			when (`expensestype`.`name` = ''سنوي'') then (`person_visitdetails`.`expenses_amount_8` / 12) 
			end)),0) 
		from `person_visitdetails` 
		left join `expensestype` on `person_visitdetails`.`expensestype_8` = `expensestype`.`id`  
		left join `person` on `person`.`id` = `person_visitdetails`.`person_id`  
		left join `person_family` on `person_family`.`person_id` = `person`.`id`  
		left join person_state on person_state.person_id = person_family.`person_id`
		left join personstate on person_state.personstate_id = personstate.id	
		
	 

		where person_visitdetails.`family_visit_id` = family_visit.id
		and person_state.current_state = 1 and personstate.type like ''Active'' 
	)
,0) AS `Expenses_Study_Fees`
		
,ifnull(
	(select round(sum((case 
			when (`expensestype`.`name` = ''شهري'') then `person_visitdetails`.`expenses_amount_4` 
			when (`expensestype`.`name` = ''سنوي'') then (`person_visitdetails`.`expenses_amount_4` / 12) 
			end)),0) 
		from `person_visitdetails` 
		left join `expensestype` on `person_visitdetails`.`expensestype_4` = `expensestype`.`id` 
		left join `person` on `person`.`id` = `person_visitdetails`.`person_id`  
		left join `person_family` on `person_family`.`person_id` = `person`.`id`  
		left join person_state on person_state.person_id = person_family.`person_id`
		left join personstate on person_state.personstate_id = personstate.id	
		
	
		
		where person_visitdetails.`family_visit_id` = family_visit.id
		and person_state.current_state = 1 and personstate.type like ''Active'' 
	)
,0) AS `Expenses_Diapers`
		
,ifnull(
	(select round(sum((case 
			when (`expensestype`.`name` = ''شهري'') then `person_visitdetails`.`expenses_amount_5` 
			when (`expensestype`.`name` = ''سنوي'') then (`person_visitdetails`.`expenses_amount_5` / 12) 
			end)),0) 
		from `person_visitdetails` 
		left join `expensestype` on `person_visitdetails`.`expensestype_5` = `expensestype`.`id`  
		left join `person` on `person`.`id` = `person_visitdetails`.`person_id`  
		left join `person_family` on `person_family`.`person_id` = `person`.`id`  
		left join person_state on person_state.person_id = person_family.`person_id`
		left join personstate on person_state.personstate_id = personstate.id	
		
	

		where person_visitdetails.`family_visit_id` = family_visit.id
		and person_state.current_state = 1 and personstate.type like ''Active'' 
	)
,0) AS `Expenses_Milk`
		
,(( ifnull(`family_visitdetails`.`expenses_amount_7_home`,0) * ifnull(`family_visitdetails`.`amper_number_7_home`,0) ) * 4
) AS `Expenses_Amps`
	
,ifnull(
	(select sum(((`person_workexp`.`expensesAmperNumber_7` * 4) * 35000)) 
			from `person_workexp` 
			left join `person` on `person`.`id` = `person_workexp`.`person_id` 
			left join `person_family` on `person_family`.`person_id` = `person`.`id`
			left join person_state on person_state.person_id = person_family.`person_id`
			left join personstate on person_state.personstate_id = personstate.id	
			
		
			where person_workexp.`visit_id` = family_visit.id 
			and person_state.current_state = 1 and personstate.type like ''Active'' 
	)
,0) AS `Expenses_Work_Amps`
			
,ifnull(`family_visitdetails`.`expenses_amount_2_home`,0) AS `Expenses_Family_Transportation`

,ifnull(
	(select round(sum((case 
			when (`expensestype`.`name` = ''شهري'') then `person_visitdetails`.`expenses_amount_2` 
			when (`expensestype`.`name` = ''سنوي'') then (`person_visitdetails`.`expenses_amount_2` / 12) 
			end)),0) 
		from `person_visitdetails` 
		left join `expensestype` on `person_visitdetails`.`expensestype_2` = `expensestype`.`id` 
		left join `person` on `person`.`id` = `person_visitdetails`.`person_id` 
		left join `person_family` on `person_family`.`person_id` = `person`.`id`
		left join person_state on person_state.person_id = person_family.`person_id`
		left join personstate on person_state.personstate_id = personstate.id	
	
	
		where person_visitdetails.`family_visit_id` = family_visit.id
		and person_state.current_state = 1 and personstate.type like ''Active'' 
	)
,0) AS `Expenses_Study_Transportion`
			
,ifnull(round((case 
			when (`homerentexpensestype`.`name` = ''شهري'') then `family_visitdetails`.`expenses_amount_6_12_home` 
			when (`homerentexpensestype`.`name` = ''سنوي'') then (`family_visitdetails`.`expenses_amount_6_12_home` / 12) 
			end)
				,0),0) AS `Expenses_House_Rent`
	
,ifnull(
	(select round(sum((case 
			when (`expensestype`.`name` = ''شهري'') then `person_workexp`.`expenses_amount_6` 
			when (`expensestype`.`name` = ''سنوي'') then (`person_workexp`.`expenses_amount_6` / 12) 
			end)),0) 
		from `person_workexp` 
		left join `person` on `person`.`id` = `person_workexp`.`person_id` 
		left join `expensestype` on `person_workexp`.`expensestype_6` = `expensestype`.`id` 
		left join `person_family` on `person_family`.`person_id` = `person`.`id`
		left join person_state on person_state.person_id = person_family.`person_id`
		left join personstate on person_state.personstate_id = personstate.id	
		
	
		where person_workexp.`visit_id` = family_visit.id
		and person_state.current_state = 1 and personstate.type like ''Active'' 
	)
,0) AS `Expenses_Work_Rent`
			
,ifnull(
	(select round(sum((case 
			when (`expensestype`.`name` = ''شهري'') then `person_workexp`.`expenses_amount_23` 
			when (`expensestype`.`name` = ''سنوي'') then (`person_workexp`.`expenses_amount_23` / 12) 
			end)),0) 
		from `person_workexp` 
		left join `person` on `person`.`id` = `person_workexp`.`person_id`  
		left join `expensestype` on `person_workexp`.`expensestype_23` = `expensestype`.`id`  
		left join `person_family` on `person_family`.`person_id` = `person`.`id`
		left join person_state on person_state.person_id = person_family.`person_id`
		left join personstate on person_state.personstate_id = personstate.id	
		
		where person_workexp.`visit_id` = family_visit.id
		and person_state.current_state = 1 and personstate.type like ''Active'' 
	)
,0) AS `Expenses_Work_Electricity`
			
,ifnull(
	(select round(sum((case 
			when (`expensestype`.`name` = ''شهري'') then `person_workexp`.`expenses_amount_17` 
			when (`expensestype`.`name` = ''سنوي'') then (`person_workexp`.`expenses_amount_17` / 12) 
			end)),0) 
		from `person_workexp` 
		left join `person` on `person`.`id` = `person_workexp`.`person_id` 
		left join `expensestype` on `person_workexp`.`expensestype_17` = `expensestype`.`id` 
		left join `person_family` on `person_family`.`person_id` = `person`.`id` 
		left join person_state on person_state.person_id = person_family.`person_id`
		left join personstate on person_state.personstate_id = personstate.id	
		
	 
		where person_workexp.`visit_id` = family_visit.id
		and person_state.current_state = 1 and personstate.type like ''Active'' 
	)
,0) AS `Expenses_Work_Solar`
			
,ifnull(
	(select round(sum((case 
			when (`expensestype`.`name` = ''شهري'') then `person_workexp`.`expenses_amount_15` 
			when (`expensestype`.`name` = ''سنوي'') then (`person_workexp`.`expenses_amount_15` / 12) 
			end)),0) 
		from `person_workexp` 
		left join `person` on `person`.`id` = `person_workexp`.`person_id` 
		left join `expensestype` on `person_workexp`.`expensestype_15` = `expensestype`.`id` 
		left join `person_family` on `person_family`.`person_id` = `person`.`id`  
		left join person_state on person_state.person_id = person_family.`person_id`
		left join personstate on person_state.personstate_id = personstate.id	
		
	
		where person_workexp.`visit_id` = family_visit.id
		and person_state.current_state = 1 and personstate.type like ''Active'' 
	)
,0) AS `Expenses_Work_Gen`
			
,ifnull(
	(select round(sum((case 
			when (`expensestype`.`name` = ''شهري'') then `person_workexp`.`expenses_amount_16` 
			when (`expensestype`.`name` = ''سنوي'') then (`person_workexp`.`expenses_amount_16` / 12) 
			end)),0) 
		from `person_workexp` 
		left join `person` on `person`.`id` = `person_workexp`.`person_id` 
		left join `expensestype` on `person_workexp`.`expensestype_16` = `expensestype`.`id`  
		left join `person_family` on `person_family`.`person_id` = `person`.`id`  
		left join person_state on person_state.person_id = person_family.`person_id`
		left join personstate on person_state.personstate_id = personstate.id	
		
	

		where person_workexp.`visit_id` = family_visit.id
		and person_state.current_state = 1 and personstate.type like ''Active'' 		
	)
,0) AS `Expenses_Work_Bat`
			
,ifnull(
	(select round(sum((case 
			when (`expensestype`.`name` = ''شهري'') then `family_cars`.`expenses_amount_18` 
			when (`expensestype`.`name` = ''سنوي'') then (`family_cars`.`expenses_amount_18` / 12) 
			end)),0) 
		from `family_cars` 
		left join `hometype` on `hometype`.`id` = `family_cars`.`asset_hometype_id` 
		left join `expensestype` on `family_cars`.`expensestype_18` = `expensestype`.`id`  
		

		where `hometype`.`name_en` = ''Owned'' 
		and `family_cars`.`loss_4` = ''0''
		and family_cars.visit_id = family_visit.id
	)
,0) AS `Expenses_Car_Fule`
				
,ifnull(`family_visitdetails`.`expenses_amount_20`,0) AS `Expenses_Cleaning_Materials`
,ifnull(`family_visitdetails`.`expenses_amount_3`,0) AS `Expenses_Phone`
,ifnull(`family_visitdetails`.`expenses_amount_19`,0) AS `Expenses_Water`
,ifnull(`family_visitdetails`.`expenses_amount_21`,0) AS `Expenses_Smoking`
,ifnull(`family_visitdetails`.`expenses_amount_22`,0) AS `Expenses_Pets`
,ifnull(`family_visitdetails`.`expenses_amount_10`,0) AS `Expenses_Other`

,ifnull(round((case `family_visitdetails`.`expenses_1` 
			when 1 then (case 
							(select count(`person`.`id`) 
								from `person` 
								left join `person_family` on `person_family`.`person_id` = `person`.`id` 
								left join person_state on person_state.person_id = person_family.`person_id`
								left join personstate on person_state.personstate_id = personstate.id	
								
								where `person_family`.`family_id` = `family`.`id` 
								and person_state.current_state = 1 and personstate.type like ''Active'' 
							) 
						when 0 then 0 
						when 1 then (200000 * 0.066) 
						when 2 then (200000 * 0.066) 
						when 3 then (400000 * 0.066) 
						when 4 then (400000 * 0.066) 
						when 5 then (600000 * 0.066) 
						when 6 then (600000 * 0.066) 
						else (800000 * 0.066) 
						end) 
			when 2 then (case 
							(select count(`person`.`id`) 
								from `person` 
								left join `person_family` on `person_family`.`person_id` = `person`.`id` 
								left join person_state on person_state.person_id = person_family.`person_id`
								left join personstate on person_state.personstate_id = personstate.id	
								
								where `person_family`.`family_id` = `family`.`id` 
								and person_state.current_state = 1 and personstate.type like ''Active'' 
							)
						when 0 then 0 
						when 1 then 200000 
						when 2 then 200000 
						when 3 then 400000 
						when 4 then 400000 
						when 5 then 600000 
						when 6 then 600000 
						else 800000 
						end) 
			when 3 then (case 
							(select count(`person`.`id`) 
								from `person` 
								left join `person_family` on `person_family`.`person_id` = `person`.`id` 
								left join person_state on person_state.person_id = person_family.`person_id`
								left join personstate on person_state.personstate_id = personstate.id	
								
								where `person_family`.`family_id` = `family`.`id` 
								and person_state.current_state = 1 and personstate.type like ''Active'' 
							) 
						when 0 then 0 
						when 1 then (200000 * 1.33) 
						when 2 then (200000 * 1.33) 
						when 3 then (400000 * 1.33) 
						when 4 then (400000 * 1.33) 
						when 5 then (600000 * 1.33)
						when 6 then (600000 * 1.33) 
						else (800000 * 1.33) 
						end) 
			else 0 
			end),0),0) AS `Expenses_Food`
			
,ifnull(round((case 
		when (`family_visitdetails`.`expenses_amount_11` <= 100000) then `family_visitdetails`.`expenses_amount_11` 
		when ((`family_visitdetails`.`expenses_amount_11` >= 100001) 
			or (`family_visitdetails`.`expenses_amount_11` <= 1000000)) then (`family_visitdetails`.`expenses_amount_11` / 12) 
		when ((`family_visitdetails`.`expenses_amount_11` >= 1000001) 
			or (`family_visitdetails`.`expenses_amount_11` <= 10000000)) then (`family_visitdetails`.`expenses_amount_11` / 24) 
		when (`family_visitdetails`.`expenses_amount_11` >= 10000001) then (`family_visitdetails`.`expenses_amount_11` / 48) 
		end)
		,0),0) AS `Expenses_Credits`
		
,(case `family_visitdetails`.`income_11` 
		when 1 then ''يوجد ويصرف'' 
		when 2 then ''يوجد ولا يصرف'' 
		when 3 then ''لا يوجد مدخرات'' 
		else '' '' end) AS `Saving` 
		
from `family_visit`
 left join `family_visitdetails` on `family_visitdetails`.`family_visit_id` = `family_visit`.`id`
 left join `family` on `family`.`id` = `family_visit`.`family_id`
 left join `parish` on `parish`.`id` = `family`.`parish_id`
 left join `hometype` on `family_visitdetails`.`hometype_id` = `hometype`.`id`
 left join `beds` on `beds`.`id` = `family_visitdetails`.`beds_id`
 left join `livingroom` on `livingroom`.`id` = `family_visitdetails`.`livingroom_id`
 left join `expensestype` `rentperiod` on `family_visitdetails`.`expensestype_6_12_home` = `rentperiod`.`id`
 left join `aidperiod` `foodbasketaidperiod` on `family_visitdetails`.`aidperiod_11` = `foodbasketaidperiod`.`id`
 left join `expensestype` `homerentexpensestype` on `family_visitdetails`.`expensestype_6_12_home` = `homerentexpensestype`.`id`
 left join `aidperiod` `financialrelationaidperiod` on `financialrelationaidperiod`.`id` = `family_visitdetails`.`aidperiod_30`

';

Set @sql1 = CONCAT(@sql1,@where1,@groupby1);

SET @sql2 = ' CREATE TABLE IF NOT EXISTS t22
  select `details`.`Family_ID` AS `Family_ID`
,`details`.`Visit_ID` AS `Visit_ID`
,`details`.`visit_name` AS `Visit_Name`
,(
	  `details`.`Income_Work` 
	+ `details`.`Income_Retirement_Salary` 
	+ `details`.`Income_Rented_House` 
	+ `details`.`Income_Financial_relation_Aid`
) AS `Total_Income`	
,(
	  `details`.`Expenses_Medicine` 
	+ `details`.`Expenses_Study_Fees` 
	+ `details`.`Expenses_Diapers` 
	+ `details`.`Expenses_Milk` 
	+ `details`.`Expenses_Amps` 
	+ `details`.`Expenses_Work_Amps` 
	+ `details`.`Expenses_Family_Transportation` 
	+ `details`.`Expenses_Study_Transportion` 
	+ `details`.`Expenses_House_Rent` 
	+ `details`.`Expenses_Work_Rent` 
	+ `details`.`Expenses_Work_Electricity`  
	+ `details`.`Expenses_Work_Solar` 
	+ `details`.`Expenses_Work_Gen` 
	+ `details`.`Expenses_Work_Bat` 
	+ `details`.`Expenses_Car_Fule`  
	+ `details`.`Expenses_Cleaning_Materials` 
	+ `details`.`Expenses_Phone` 
	+ `details`.`Expenses_Water` 
	+ `details`.`Expenses_Smoking` 
	+ `details`.`Expenses_Pets` 
	+ `details`.`Expenses_Other` 
	+ `details`.`Expenses_Food` 
	+ `details`.`Expenses_Credits`
) AS `Total_Expenses` 
from `t21` `details`
';

SET @sql3 = ' CREATE TABLE IF NOT EXISTS t23
  select `details`.`Family_ID` AS `Family_ID`
,`details`.`Family_Code` AS `Family_Code`
,`details`.`Visit_ID` AS `Visit_ID`
,`details`.`visit_name` AS `Visit_Name`

,`details`.`Parish` AS `Parish`
,`details`.`Num_of_WithDesies` AS `Num_of_WithDesies`

,ifnull(
	round(
		(case when (`details`.`Num_of_WithDesies` = 0) then 0 
			  when (`details`.`Num_of_WithDesies` = 1) then 1.66 
			  when (`details`.`Num_of_WithDesies` = 2) then 3.33 
			  when (`details`.`Num_of_WithDesies` >= 3) then 4.99
			  end)
		,3)
	,0) AS `WithDesies_Mark`
	
,`details`.`Num_of_WithFatalorDisability` AS `Num_of_WithFatalorDisability`

,ifnull(
	round(
		(case when (`details`.`Num_of_WithFatalorDisability` = 0) then 0 
		      when (`details`.`Num_of_WithFatalorDisability` = 1) then 6.66 
			  when (`details`.`Num_of_WithFatalorDisability` = 2) then 8.33 
			  when (`details`.`Num_of_WithFatalorDisability` >= 3) then 9.99 
			  end)
		,3)
	,0) AS `WithFatalorDisability_Mark`
	
,`details`.`isMedical_Value` AS `isMedical_Value`
,`details`.`isMedical_Box` AS `isMedical_Box`

,ifnull(
	round(
		(case when ((`details`.`isMedical_Value` + `details`.`isMedical_Box`) <> 0) then (-(1) * 1.66) 
			  else 0 end)
		,3)
	,0) AS `Medical_Aid_Mark`
	
,`details`.`Food_Avg` AS `Food_Avg`
,ifnull(
	round(
		(case when (`details`.`Food_Avg` = ''Under average'') then 9.99 
			  when (`details`.`Food_Avg` = ''Average'') then 6.66 
			  when (`details`.`Food_Avg` = ''Over average'') then 3.33 end)
		,3)
	,0) AS `Food_Avg_Mark`

,`details`.`Food_Basket_Aidperiod` AS `Food_Basket_Aidperiod`
,`details`.`isFood_Basket` AS `isFood_Basket`
,`details`.`isMeal` AS `isMeal`

,((case when ((`details`.`Food_Basket_Aidperiod` = ''Monthly'') or (`details`.`Food_Basket_Aidperiod` = ''Every two months'')) then 1 
		else 0 
		end) 
	* ifnull(
			round(
				(case when (`details`.`isFood_Basket` = 0) then 0 
					  when (`details`.`isFood_Basket` = 1) then (-(1) * 1.66) end)
				,3)
			,0)) AS `Food_Basket_Mark`
			
,ifnull(round(
	(case when (`details`.`isMeal` = 0) then 0 
		  when (`details`.`isMeal` = 1) then (-(1) * 1.66) end)
	,3),0) AS `Meal_Mark`
	
,`details`.`Num_of_Workers` AS `Num_of_Workers`
,`details`.`Num_of_Members` AS `Num_of_Members`

,ifnull(round(
	(case when (((`details`.`Num_of_Workers` / `details`.`Num_of_Members`) * 100) <= 25) then 6.66 
		  when ((((`details`.`Num_of_Workers` / `details`.`Num_of_Members`) * 100) > 25) 
			and (((`details`.`Num_of_Workers` / `details`.`Num_of_Members`) * 100) <= 50)) then 3.33 
		  when (((`details`.`Num_of_Workers` / `details`.`Num_of_Members`) * 100) > 50) then 1.66 
		  end)
	,3),0) AS `Workers_Mark`
	
,(select 
	ifnull(
		round(
			avg(`person_work_need_level`.`Person_Work_Need_level`)
		,4)
	,0) 
	from t20 `person_work_need_level` 
	where (`person_work_need_level`.`family_id` = `details`.`Family_ID`)) AS `WorkType_Avg_Mark`
	
,`details`.`Num_of_Educated` AS `Num_of_Educated`
,ifnull(
	round(
		(case when (((`details`.`Num_of_Educated` / `details`.`Num_of_Members`) * 100) <= 25) then 9.99 
			  when ((((`details`.`Num_of_Educated` / `details`.`Num_of_Members`) * 100) > 25) 
				and (((`details`.`Num_of_Educated` / `details`.`Num_of_Members`) * 100) <= 50)) then 6.66 
			  when ((((`details`.`Num_of_Educated` / `details`.`Num_of_Members`) * 100) > 50) 
				and (((`details`.`Num_of_Educated` / `details`.`Num_of_Members`) * 100) <= 75)) then 3.33 
			  when (((`details`.`Num_of_Educated` / `details`.`Num_of_Members`) * 100) > 75) then 1.66 end)
		,3)
	,0) AS `Educated_Mark`

,`details`.`Num_of_Students` AS `Num_of_Students`
,ifnull(round((case when (`details`.`Num_of_Students` = 0) then 0 
					when (`details`.`Num_of_Students` = 1) then 4.99 
					when (`details`.`Num_of_Students` = 2) then 8.33 
					when (`details`.`Num_of_Students` >= 3) then 9.99 end)
				,3)
			,0) AS `Students_Mark`
,`details`.`Num_of_PuplicSchools` AS `Num_of_PuplicSchools`
						
,ifnull(round((case when (`details`.`Num_of_PuplicSchools` = 0) then 0 
					when (`details`.`Num_of_PuplicSchools` = 1) then 4.99 
					when (`details`.`Num_of_PuplicSchools` = 2) then 6.66 
					when (`details`.`Num_of_PuplicSchools` >= 3) then 8.33 end)
		,3),0) AS `PuplicSchools_Students_Mark`
		
,`details`.`Num_of_PrivateSchools` AS `Num_of_PrivateSchools`

,ifnull(round((case when (`details`.`Num_of_PrivateSchools` = 0) then 0 
					when (`details`.`Num_of_PrivateSchools` = 1) then (-(1) * 6.66) 
					when (`details`.`Num_of_PrivateSchools` = 2) then (-(1) * 8.33) 
					when (`details`.`Num_of_PrivateSchools` >= 3) then (-(1) * 9.99) end)
		,3),0) AS `PrivateSchools_Students_Mark`
		
,`details`.`Home_Type` AS `Home_Type`
,`details`.`Num_of_Heirs` AS `Num_of_Heirs`

,ifnull(round((case when (`details`.`Home_Type` = ''ملك'') then 1.66 
					when (`details`.`Home_Type` = ''قرض'') then 4.99 
					when (`details`.`Home_Type` = ''آجار'') then 8.33 
					when (`details`.`Home_Type` = ''آجار قديم'') then 3.33 
					when (`details`.`Home_Type` = ''وقف كنسي فروغ'') then 1.66 
					when (`details`.`Home_Type` = ''وقف كنسي آجار'') then 8.33 
					when (`details`.`Home_Type` = ''ورثة'') then (case 
													when (`details`.`Num_of_Heirs` <= 1) then 0 
													when ((`details`.`Num_of_Heirs` = 2) or (`details`.`Num_of_Heirs` = 3)) then 1.66 
													when ((`details`.`Num_of_Heirs` = 4) or (`details`.`Num_of_Heirs` = 5)) then 3.33 
													when (`details`.`Num_of_Heirs` > 5) then 4.99 
													else 0 end) 
					when (`details`.`Home_Type` = ''إعارة'') then 3.33 
					when (`details`.`Home_Type` = ''دار عجزة'') then 9.99 
					when (`details`.`Home_Type` = ''رهن عقاري'') then 6.66 
					else 0 end)
		,3),0) AS `Home_Type_Mark`
,`details`.`Num_of_Rooms` AS `Num_of_Rooms`
,ifnull(round((case when (`details`.`Num_of_Rooms` = 0) then 0 
					when (`details`.`Num_of_Rooms` = 1) then 9.99 
					when (`details`.`Num_of_Rooms` = 2) then 8.33 
					when (`details`.`Num_of_Rooms` = 3) then 6.66 
					when (`details`.`Num_of_Rooms` = 4) then 4.99 
					when (`details`.`Num_of_Rooms` = 5) then 3.33 
					when (`details`.`Num_of_Rooms` > 5) then 1.66 end)
	,3),0) AS `Rooms_Mark`
	
,`details`.`Refrigerator` AS `Refrigerator`
,ifnull(round((case when (`details`.`Refrigerator` = ''available'') then 1.66 
					when (`details`.`Refrigerator` = ''Not available'') then 9.99 
					when (`details`.`Refrigerator` = ''invalid'') then 3.33 end)
	,3),0) AS `Refrigerator_Mark`

,`details`.`Washing_Machine` AS `Washing_Machine`
,ifnull(round((case when (`details`.`Washing_Machine` = ''available'') then 1.66 
					when (`details`.`Washing_Machine` = ''Not available'') then 9.99 
					when (`details`.`Washing_Machine` = ''invalid'') then 3.33 end)
	,3),0) AS `Washing_Machine_Mark`
	
,`details`.`Oven` AS `Oven`
,ifnull(round((case when (`details`.`Oven` = ''available'') then 1.66 
					when (`details`.`Oven` = ''Not available'') then 9.99 
					when (`details`.`Oven` = ''invalid'') then 3.33 end)
	,3),0) AS `Oven_Mark`
	
,`details`.`Num_of_ConditioningDevices` AS `Num_of_ConditioningDevices`
,ifnull(round((case when (`details`.`Num_of_ConditioningDevices` = 0) then 9.99 
					when (`details`.`Num_of_ConditioningDevices` = 1) then 6.66 
					when (`details`.`Num_of_ConditioningDevices` = 2) then 4.99 
					when (`details`.`Num_of_ConditioningDevices` = 3) then 3.33 
					when (`details`.`Num_of_ConditioningDevices` >= 4) then 1.66 end)
	,3),0) AS `ConditioningDevices_Mark`
	
,`details`.`Beds` AS `Beds`
,ifnull(round((case when (`details`.`Beds` = ''عدد أسرة كافي'') then 1.66 
					when (`details`.`Beds` = ''لا يوجد عدد أسرة كافي'') then 6.66 
					when (`details`.`Beds` = ''لا يوجد أسرة على الإطلاق'') then 9.99 end)
	,3),0) AS `Beds_Mark`
	
,`details`.`LivingRoom` AS `livingroom`
,ifnull(round((case when (`details`.`LivingRoom` = ''يوجد غرفة معيشة'') then 1.66 
					when (`details`.`LivingRoom` = ''لا يوجد غرفة معيشة - يجلسون على كراسي بلاستيك'') then 4.99 
					when (`details`.`LivingRoom` = ''لا يوجد غرفة معيشة - يجلسون على الأرض'') then 9.99 
					else 0 end)
	,3),0) AS `livingroom_Mark`
					
,`details`.`Humidity` AS `Humidity`
,ifnull(round((case when (`details`.`Humidity` = ''لا يوجد'') then 1.66 
					when (`details`.`Humidity` = ''وسط'') then 4.99 
					when (`details`.`Humidity` = ''عالية'') then 9.99 
					else 0 end)
	,3),0) AS `Humidity_Mark`
	
,`details`.`Broken_Windows` AS `Broken_Windows`
,ifnull(round((case when (`details`.`Broken_Windows` = ''لا يوجد'') then 1.66 
					when (`details`.`Broken_Windows` = ''وسط'') then 4.99 
					when (`details`.`Broken_Windows` = ''عالية'') then 9.99 
					else 0 end),3),0) AS `Broken_Windows_Mark`
					
,`details`.`Broken_walls` AS `Broken_walls`
,ifnull(round((case when (`details`.`Broken_walls` = ''لا يوجد'') then 1.66 
					when (`details`.`Broken_walls` = ''وسط'') then 4.99 
					when (`details`.`Broken_walls` = ''عالية'') then 9.99 
					else 0 end)
	,3),0) AS `Broken_walls_Mark`
	
,`details`.`Bad_Elec` AS `Bad_Elec`
,ifnull(round((case when (`details`.`Bad_Elec` = ''سيئة'') then 9.99 
					when (`details`.`Bad_Elec` = ''وسط'') then 4.99 
					when (`details`.`Bad_Elec` = ''جيدة'') then 1.66 else 0 end)
	,3),0) AS `Bad_Elec_Mark`,`details`.`Bad_Water` AS `Bad_Water`
	
,ifnull(round((case when (`details`.`Bad_Water` = ''سيئة'') then 9.99 
					when (`details`.`Bad_Water` = ''وسط'') then 4.99 
					when (`details`.`Bad_Water` = ''جيدة'') then 1.66 
					else 0 end)
	,3),0) AS `Bad_Water_Mark`
	
,`details`.`isSelling_House_Appliances` AS `isSelling_House_Appliances`
,`details`.`isMain_House_Appliances` AS `isMain_House_Appliances`
,`details`.`isUnwanted_House_Appliances` AS `isUnwanted_House_Appliances`

,ifnull(round((case when (`details`.`isSelling_House_Appliances` = ''No'') then 0 
					when (`details`.`isSelling_House_Appliances` = ''Yes'') then (case 
															when (`details`.`isMain_House_Appliances` = ''Yes'') then 9.99 
															else 0 end) 
					end)
	,3),0) AS `Selling_Main_House_Appliances_Mark`
	
,ifnull(round((case when (`details`.`isSelling_House_Appliances` = ''No'') then 0 
					when (`details`.`isSelling_House_Appliances` = ''Yes'') then (case 
															when (`details`.`isUnwanted_House_Appliances` = ''Yes'') then 4.99 
															else 0 end) 
					end)
	,3),0) AS `Selling_Unwanted_House_Appliances_Mark`
	
,`details`.`Num_of_Cars` AS `Num_of_Cars`
,ifnull(round((case when (`details`.`Num_of_Cars` = 0) then 0 
					when (`details`.`Num_of_Cars` = 1) then (-(1) * 1.66) 
					when (`details`.`Num_of_Cars` = 2) then (-(1) * 3.33) 
					when (`details`.`Num_of_Cars` >= 3) then (-(1) * 8.33) end)
	,3),0) AS `Cars_Mark`
	
,`details`.`Num_of_Houses` AS `Num_of_Houses`
,ifnull(round((case when (`details`.`Num_of_Houses` = 0) then 3.33 
					when (`details`.`Num_of_Houses` = 1) then 0 
					when (`details`.`Num_of_Houses` = 2) then (-(1) * 4.99) 
					when (`details`.`Num_of_Houses` >= 3) then (-(1) * 8.33) end)
	,3),0) AS `Houses_Mark`
	
,`details`.`Num_of_Workplaces` AS `Num_of_Workplaces`
,ifnull(round((case when (`details`.`Num_of_Workplaces` = 0) then 0 
					when (`details`.`Num_of_Workplaces` = 1) then (-(1) * 1.66) 
					when (`details`.`Num_of_Workplaces` = 2) then (-(1) * 4.99) 
					when (`details`.`Num_of_Workplaces` >= 3) then (-(1) * 9.99) end)
	,3),0) AS `Workplaces_Mark`
	
,`details`.`Num_of_Lands` AS `Num_of_Lands`
,ifnull(round((case when (`details`.`Num_of_Lands` = 0) then 0 
					when (`details`.`Num_of_Lands` = 1) then (-(1) * 4.99) 
					when (`details`.`Num_of_Lands` = 2) then (-(1) * 8.33) 
					when (`details`.`Num_of_Lands` >= 3) then (-(1) * 9.99) end)
	,3),0) AS `Lands_Mark`
	
,`details`.`Num_of_Factories` AS `Num_of_Factories`
,ifnull(round((case when (`details`.`Num_of_Factories` = 0) then 0 
					when (`details`.`Num_of_Factories` = 1) then (-(1) * 6.66) 
					when (`details`.`Num_of_Factories` = 2) then (-(1) * 8.33) 
					when (`details`.`Num_of_Factories` >= 3) then (-(1) * 9.99) end)				
	,3),0) AS `Factories_Mark`
,`family_financial`.`Total_Income` AS `Total_Income`
,`family_financial`.`Total_Expenses` AS `Total_Expenses`

,ifnull(round((case when (`family_financial`.`Total_Income` > `family_financial`.`Total_Expenses`) then 1.66 
					when (`family_financial`.`Total_Income` = `family_financial`.`Total_Expenses`) then 3.33 
					else (case 
							when (((`family_financial`.`Total_Income` / `family_financial`.`Total_Expenses`) * 100) > 80) then 4.99 
							when ((((`family_financial`.`Total_Income` / `family_financial`.`Total_Expenses`) * 100) > 60) and (((`family_financial`.`Total_Income` / `family_financial`.`Total_Expenses`) * 100) <= 80)) then 6.66 
							when ((((`family_financial`.`Total_Income` / `family_financial`.`Total_Expenses`) * 100) > 40) and (((`family_financial`.`Total_Income` / `family_financial`.`Total_Expenses`) * 100) <= 60)) then 8.33 
							when ((((`family_financial`.`Total_Income` / `family_financial`.`Total_Expenses`) * 100) > 20) and (((`family_financial`.`Total_Income` / `family_financial`.`Total_Expenses`) * 100) <= 40)) then 9.99 
							when (((`family_financial`.`Total_Income` / `family_financial`.`Total_Expenses`) * 100) <= 20) then 9.99 end) 
				end)
	,3),0) AS `I/E_Mark`

,`details`.`Saving` AS `Saving`
,ifnull(round((case when (`details`.`Saving` = ''يوجد ويصرف'') then (-(1) * 1.66) 
					when (`details`.`Saving` = ''يوجد ولا يصرف'') then (-(1) * 4.99) 
					when (`details`.`Saving` = ''لا يوجد مدخرات'') then 0 else 0 end)
	,3),0) AS `Saving_Mark`
	
,`details`.`isSolar_Power` AS `isSolar_Power`
,ifnull(round((case when (`details`.`isSolar_Power` = 0) then 9.99 
					when (`details`.`isSolar_Power` = 1) then 0 end)
	,3),0) AS `Solar_Power_Mark`

,`details`.`isBattery` AS `isBattery`
,ifnull(round((case when (`details`.`isBattery` = 0) then 9.99 
					when (`details`.`isBattery` = 1) then 3.33 end)
	,3),0) AS `Battery_Mark`
	
,`details`.`isAmps` AS `isAmps`
,`details`.`Num_of_Amps` AS `Num_of_Amps`
,ifnull(round(((case when (`details`.`isAmps` = 0) then 9.99 
					 when (`details`.`isAmps` = 1) then 4.99 end) 
			 + (case when (`details`.`Num_of_Amps` > 2) then (-(1) * 1.66) 
					 else 0 end))
	,3),0) AS `Amps_Mark`
	
,`details`.`isElectricity` AS `isElectricity`
,ifnull(round((case when (`details`.`isElectricity` = 0) then 9.99 
					when (`details`.`isElectricity` = 1) then 1.66 end)
	,3),0) AS `Electricity_Mark`
	
,`details`.`Num_of_Lazy` AS `Num_of_Lazy`
,ifnull(round(((`details`.`Num_of_Lazy` * -(1)) * 1.66),3),0) AS `Lazy_Mark`

,`details`.`ReceiverAge` AS `ReceiverAge`
,`details`.`Husband/Wife_Age` AS `Husband/Wife_Age`
,ifnull(round((case 
	when ((`details`.`ReceiverAge` > 25) and (`details`.`ReceiverAge` < 40) 
		and (`details`.`Husband/Wife_Age` > 25) and (`details`.`Husband/Wife_Age` < 40)) then (-(1) * 1.66) 
	when ((`details`.`ReceiverAge` > 25) and (`details`.`ReceiverAge` < 40) and (`details`.`Husband/Wife_Age` = 0)) then (-(1) * 1.66) 
	when ((`details`.`ReceiverAge` = 0) and (`details`.`Husband/Wife_Age` > 25) and (`details`.`Husband/Wife_Age` < 40)) then (-(1) * 1.66) 
	else 0 end),3),0) AS `Young_Mark` 

from t21 `details` 
left join t22 `family_financial` on `details`.`Visit_ID` = `family_financial`.`Visit_ID` 
';

SET @sqlmarks = ' CREATE TABLE IF NOT EXISTS tmarks
select 
 `precalculated_marks`.`Family_ID` AS `Family_ID`
,`precalculated_marks`.`Family_Code` AS `Family_Code`

,`precalculated_marks`.`Visit_ID` AS `Visit_ID`
,`precalculated_marks`.`visit_name` AS `Visit_Name`

,`precalculated_marks`.`Parish` AS `Parish`
,`precalculated_marks`.`Num_of_Members` AS `Num_of_Members`
,`precalculated_marks`.`Num_of_WithDesies` AS `Num_of_WithDesies`
,`precalculated_marks`.`WithDesies_Mark` AS `WithDesies_Mark`
,`precalculated_marks`.`Num_of_WithFatalorDisability` AS `Num_of_WithFatalorDisability`
,`precalculated_marks`.`WithFatalorDisability_Mark` AS `WithFatalorDisability_Mark`
,`precalculated_marks`.`isMedical_Value` AS `isMedical_Value`
,`precalculated_marks`.`isMedical_Box` AS `isMedical_Box`
,`precalculated_marks`.`Medical_Aid_Mark` AS `Medical_Aid_Mark`

,((case 
	when (`precalculated_marks`.`WithDesies_Mark` > `precalculated_marks`.`WithFatalorDisability_Mark`) then `precalculated_marks`.`WithDesies_Mark` 
	else `precalculated_marks`.`WithFatalorDisability_Mark` end) 
	+ `precalculated_marks`.`Medical_Aid_Mark`) AS `Helth_Max_Need_Mark`
	
,`precalculated_marks`.`Food_Avg` AS `Food_Avg`
,`precalculated_marks`.`Food_Avg_Mark` AS `Food_Avg_Mark`
,`precalculated_marks`.`isFood_Basket` AS `isFood_Basket`
,`precalculated_marks`.`Food_Basket_Aidperiod` AS `Food_Basket_Aidperiod`
,`precalculated_marks`.`Food_Basket_Mark` AS `Food_Basket_Mark`
,`precalculated_marks`.`isMeal` AS `isMeal`
,`precalculated_marks`.`Meal_Mark` AS `Meal_Mark`

,((`precalculated_marks`.`Food_Avg_Mark` 
	+ `precalculated_marks`.`Food_Basket_Mark`) 
	+ `precalculated_marks`.`Meal_Mark`) AS `Food_Need_Mark`
	
,`precalculated_marks`.`Num_of_Workers` AS `Num_of_Workers`
,`precalculated_marks`.`Workers_Mark` AS `Workers_Mark`
,`precalculated_marks`.`WorkType_Avg_Mark` AS `WorkType_Avg_Mark`
,(`precalculated_marks`.`Workers_Mark` 
	+ `precalculated_marks`.`WorkType_Avg_Mark`) AS `Work_Need_Mark`
	
,`precalculated_marks`.`Num_of_Educated` AS `Num_of_Educated`
,`precalculated_marks`.`Educated_Mark` AS `Educated_Mark`
,`precalculated_marks`.`Num_of_Students` AS `Num_of_Students`
,`precalculated_marks`.`Students_Mark` AS `Students_Mark`
,`precalculated_marks`.`Num_of_PuplicSchools` AS `Num_of_PuplicSchools`
,`precalculated_marks`.`PuplicSchools_Students_Mark` AS `PuplicSchools_Students_Mark`
,`precalculated_marks`.`Num_of_PrivateSchools` AS `Num_of_PrivateSchools`
,`precalculated_marks`.`PrivateSchools_Students_Mark` AS `PrivateSchools_Students_Mark`

,round(((((`precalculated_marks`.`Educated_Mark` 
	+ `precalculated_marks`.`Students_Mark`) 
	+ `precalculated_marks`.`PuplicSchools_Students_Mark`) 
	+ `precalculated_marks`.`PrivateSchools_Students_Mark`) / 4),4) AS `Education_Avg_Need_Mark`
	
,`precalculated_marks`.`Home_Type` AS `Home_Type`
,`precalculated_marks`.`Num_of_Heirs` AS `Num_of_Heirs`
,`precalculated_marks`.`Home_Type_Mark` AS `Home_Type_Mark`
,`precalculated_marks`.`Num_of_Rooms` AS `Num_of_Rooms`
,`precalculated_marks`.`Rooms_Mark` AS `Rooms_Mark`

,round(((`precalculated_marks`.`Home_Type_Mark` 
	+ `precalculated_marks`.`Rooms_Mark`) / 2),4) AS `HomeType_Avg_Mark`
,`precalculated_marks`.`Refrigerator` AS `Refrigerator`
,`precalculated_marks`.`Refrigerator_Mark` AS `Refrigerator_Mark`
,`precalculated_marks`.`Washing_Machine` AS `Washing_Machine`
,`precalculated_marks`.`Washing_Machine_Mark` AS `Washing_Machine_Mark`
,`precalculated_marks`.`Oven` AS `Oven`,`precalculated_marks`.`Oven_Mark` AS `Oven_Mark`
,`precalculated_marks`.`Num_of_ConditioningDevices` AS `Num_of_ConditioningDevices`
,`precalculated_marks`.`ConditioningDevices_Mark` AS `ConditioningDevices_Mark`

,round((((((`precalculated_marks`.`Refrigerator_Mark` 
	+ `precalculated_marks`.`Washing_Machine_Mark`) 
	+ `precalculated_marks`.`Oven_Mark`) / 3) 
	+ `precalculated_marks`.`ConditioningDevices_Mark`) / 2),4) AS `ElectricalAppliences_Avg_Mark`
	
,`precalculated_marks`.`Beds` AS `Beds`
,`precalculated_marks`.`Beds_Mark` AS `Beds_Mark`
,`precalculated_marks`.`livingroom` AS `livingroom`
,`precalculated_marks`.`livingroom_Mark` AS `livingroom_Mark`

,round(((`precalculated_marks`.`Beds_Mark` 
	+ `precalculated_marks`.`livingroom_Mark`) / 2),4) AS `Beds_livingroom_Avg_Mark`
	
,`precalculated_marks`.`Humidity` AS `Humidity`
,`precalculated_marks`.`Humidity_Mark` AS `Humidity_Mark`
,`precalculated_marks`.`Broken_Windows` AS `Broken_Windows`
,`precalculated_marks`.`Broken_Windows_Mark` AS `Broken_Windows_Mark`
,`precalculated_marks`.`Broken_walls` AS `Broken_walls`
,`precalculated_marks`.`Broken_walls_Mark` AS `Broken_walls_Mark`
,`precalculated_marks`.`Bad_Elec` AS `Bad_Elec`
,`precalculated_marks`.`Bad_Elec_Mark` AS `Bad_Elec_Mark`
,`precalculated_marks`.`Bad_Water` AS `Bad_Water`
,`precalculated_marks`.`Bad_Water_Mark` AS `Bad_Water_Mark`

,round((((((`precalculated_marks`.`Humidity_Mark` 
	+ `precalculated_marks`.`Broken_Windows_Mark`) 
	+ `precalculated_marks`.`Broken_walls_Mark`) 
	+ `precalculated_marks`.`Bad_Elec_Mark`) 
	+ `precalculated_marks`.`Bad_Water_Mark`) / 5),4) AS `LivingConditions_Avg_Mark`
	
,`precalculated_marks`.`isSelling_House_Appliances` AS `isSelling_House_Appliances`
,`precalculated_marks`.`isMain_House_Appliances` AS `isMain_House_Appliances`
,`precalculated_marks`.`Selling_Main_House_Appliances_Mark` AS `Selling_Main_House_Appliances_Mark`
,`precalculated_marks`.`isUnwanted_House_Appliances` AS `isUnwanted_House_Appliances`
,`precalculated_marks`.`Selling_Unwanted_House_Appliances_Mark` AS `Selling_Unwanted_House_Appliances_Mark`

,round((case 
	when (`precalculated_marks`.`Selling_Main_House_Appliances_Mark` > `precalculated_marks`.`Selling_Unwanted_House_Appliances_Mark`) then `precalculated_marks`.`Selling_Main_House_Appliances_Mark` 
	else `precalculated_marks`.`Selling_Unwanted_House_Appliances_Mark` end),4) AS `SellingHouseAppliances_Avg_Mark`
	
,`precalculated_marks`.`Num_of_Cars` AS `Num_of_Cars`
,`precalculated_marks`.`Cars_Mark` AS `Cars_Mark`
,`precalculated_marks`.`Num_of_Houses` AS `Num_of_Houses`
,`precalculated_marks`.`Houses_Mark` AS `Houses_Mark`
,`precalculated_marks`.`Num_of_Workplaces` AS `Num_of_Workplaces`
,`precalculated_marks`.`Workplaces_Mark` AS `Workplaces_Mark`
,`precalculated_marks`.`Num_of_Lands` AS `Num_of_Lands`
,`precalculated_marks`.`Lands_Mark` AS `Lands_Mark`
,`precalculated_marks`.`Num_of_Factories` AS `Num_of_Factories`
,`precalculated_marks`.`Factories_Mark` AS `Factories_Mark`

,round((((((`precalculated_marks`.`Cars_Mark` 
	+ `precalculated_marks`.`Houses_Mark`) 
	+ `precalculated_marks`.`Num_of_Workplaces`) 
	+ `precalculated_marks`.`Lands_Mark`) 
	+ `precalculated_marks`.`Factories_Mark`) / 5),4) AS `RealAssets_Avg_Mark`
	
,round(((((((round(((`precalculated_marks`.`Home_Type_Mark` 
	+ `precalculated_marks`.`Rooms_Mark`) / 2),4) 
	+ round((((((`precalculated_marks`.`Refrigerator_Mark` 
	+ `precalculated_marks`.`Washing_Machine_Mark`) 
	+ `precalculated_marks`.`Oven_Mark`) / 3) 
	+ `precalculated_marks`.`ConditioningDevices_Mark`) / 2),4)) 
	+ round(((`precalculated_marks`.`Beds_Mark` + `precalculated_marks`.`livingroom_Mark`) / 2),4)) 
	+ round((((((`precalculated_marks`.`Humidity_Mark` 
	+ `precalculated_marks`.`Broken_Windows_Mark`) 
	+ `precalculated_marks`.`Broken_walls_Mark`) + `precalculated_marks`.`Bad_Elec_Mark`) 
	+ `precalculated_marks`.`Bad_Water_Mark`) / 5),4)) 
	+ round((case 
		when (`precalculated_marks`.`Selling_Main_House_Appliances_Mark` > `precalculated_marks`.`Selling_Unwanted_House_Appliances_Mark`) then `precalculated_marks`.`Selling_Main_House_Appliances_Mark` 
		else `precalculated_marks`.`Selling_Unwanted_House_Appliances_Mark` end),4)) 
	+ round((((((`precalculated_marks`.`Cars_Mark` + `precalculated_marks`.`Houses_Mark`) 
	+ `precalculated_marks`.`Num_of_Workplaces`) + `precalculated_marks`.`Lands_Mark`) 
	+ `precalculated_marks`.`Factories_Mark`) / 5),4)) / 6),4) AS `Living_Avg_Need_Mark`
	
,`precalculated_marks`.`Total_Income` AS `Total_Income`
,`precalculated_marks`.`Total_Expenses` AS `Total_Expenses`
,`precalculated_marks`.`I/E_Mark` AS `I/E_Mark`,`precalculated_marks`.`Saving` AS `Saving`
,`precalculated_marks`.`Saving_Mark` AS `Saving_Mark`
,(`precalculated_marks`.`I/E_Mark` + `precalculated_marks`.`Saving_Mark`) AS `Financial_Need_Mark`

,`precalculated_marks`.`isSolar_Power` AS `isSolar_Power`
,`precalculated_marks`.`Solar_Power_Mark` AS `Solar_Power_Mark`
,`precalculated_marks`.`isBattery` AS `isBattery`
,`precalculated_marks`.`Battery_Mark` AS `Battery_Mark`
,`precalculated_marks`.`isAmps` AS `isAmps`
,`precalculated_marks`.`Num_of_Amps` AS `Num_of_Amps`
,`precalculated_marks`.`Amps_Mark` AS `Amps_Mark`
,`precalculated_marks`.`isElectricity` AS `isElectricity`
,`precalculated_marks`.`Electricity_Mark` AS `Electricity_Mark`
,(case 
	when (`precalculated_marks`.`isSolar_Power` = 1) then 0 
	else round(((((`precalculated_marks`.`Solar_Power_Mark` + `precalculated_marks`.`Battery_Mark`)
		+ `precalculated_marks`.`Amps_Mark`) 
		+ `precalculated_marks`.`Electricity_Mark`) / 4),4) end) AS `Energy_Avg_Need_Mark`
		
,`precalculated_marks`.`Num_of_Lazy` AS `Num_of_Lazy`
,`precalculated_marks`.`Lazy_Mark` AS `Lazy_Mark`
,`precalculated_marks`.`ReceiverAge` AS `ReceiverAge`
,`precalculated_marks`.`Husband/Wife_Age` AS `Husband/Wife_Age`
,`precalculated_marks`.`Young_Mark` AS `Young_Mark`

,round(((((((((((((((case 
	when (`precalculated_marks`.`WithDesies_Mark` > `precalculated_marks`.`WithFatalorDisability_Mark`) then `precalculated_marks`.`WithDesies_Mark` 
	else `precalculated_marks`.`WithFatalorDisability_Mark` end) 
		+ `precalculated_marks`.`Medical_Aid_Mark`) + `precalculated_marks`.`Food_Avg_Mark`) 
		+ `precalculated_marks`.`Food_Basket_Mark`) + `precalculated_marks`.`Meal_Mark`) 
		+ `precalculated_marks`.`Workers_Mark`) + `precalculated_marks`.`WorkType_Avg_Mark`) 
		+ round(((((`precalculated_marks`.`Educated_Mark` + `precalculated_marks`.`Students_Mark`) 
		+ `precalculated_marks`.`PuplicSchools_Students_Mark`) + `precalculated_marks`.`PrivateSchools_Students_Mark`) / 4),4)) 
		+ round(((((((round(((`precalculated_marks`.`Home_Type_Mark` + `precalculated_marks`.`Rooms_Mark`) / 2),4) 
		+ round((((((`precalculated_marks`.`Refrigerator_Mark` + `precalculated_marks`.`Washing_Machine_Mark`) 
		+ `precalculated_marks`.`Oven_Mark`) / 3) + `precalculated_marks`.`ConditioningDevices_Mark`) / 2),4)) 
		+ round(((`precalculated_marks`.`Beds_Mark` + `precalculated_marks`.`livingroom_Mark`) / 2),4)) 
		+ round((((((`precalculated_marks`.`Humidity_Mark` + `precalculated_marks`.`Broken_Windows_Mark`) 
		+ `precalculated_marks`.`Broken_walls_Mark`) + `precalculated_marks`.`Bad_Elec_Mark`) 
		+ `precalculated_marks`.`Bad_Water_Mark`) / 5),4)) 
		+ round((case 
			when (`precalculated_marks`.`Selling_Main_House_Appliances_Mark` > `precalculated_marks`.`Selling_Unwanted_House_Appliances_Mark`) then `precalculated_marks`.`Selling_Main_House_Appliances_Mark` 
			else `precalculated_marks`.`Selling_Unwanted_House_Appliances_Mark` end),4)) 
				+ round((((((`precalculated_marks`.`Cars_Mark` + `precalculated_marks`.`Houses_Mark`) 
				+ `precalculated_marks`.`Num_of_Workplaces`) + `precalculated_marks`.`Lands_Mark`) 
				+ `precalculated_marks`.`Factories_Mark`) / 5),4)) / 6),4)) + `precalculated_marks`.`I/E_Mark`) 
				+ `precalculated_marks`.`Saving_Mark`) + (case when (`precalculated_marks`.`isSolar_Power` = 1) then 0 
			else round(((((`precalculated_marks`.`Solar_Power_Mark` 
				+ `precalculated_marks`.`Battery_Mark`) + `precalculated_marks`.`Amps_Mark`) 
				+ `precalculated_marks`.`Electricity_Mark`) / 4),4) end)) / 7) 
				+ ((`precalculated_marks`.`Lazy_Mark` + `precalculated_marks`.`Young_Mark`) / 2)),4) 
				
AS `Final_Mark` 
from t23 `precalculated_marks`;
 ';

 prepare stmt from @sql0;
 execute stmt;
 prepare stmt from @sql1;
 execute stmt;
 prepare stmt from @sql2;
 execute stmt;
 prepare stmt from @sql3;
 execute stmt;
 prepare stmt from @sqlmarks;
 execute stmt;

SET @sql0 = NULL;
SET @sql1 = NULL;
SET @sql2 = NULL;
SET @sql3 = NULL;
SET @sqlmarks = NULL;


 
END ;;

CREATE  PROCEDURE `family_m_final`(IN `Family_ID` INT, IN `FamilyVisit_ID` INT, IN `VisitName` VARCHAR(255))
BEGIN

DROP TABLE IF EXISTS tmarks; 

SET @sqlmarks = NULL;

SET @where1 = ' where `family_visit`.`visittype_id` = 3 '; 
SET @groupby1 = ' GROUP BY `family_visit`.`id`; ';
if (Family_ID <> -1 and Family_ID <> '' ) THEN
     SET @where1 = CONCAT(@where1, ' and family_visit.family_id = ' , Family_ID );
     END IF;
if (FamilyVisit_ID <> -1 and FamilyVisit_ID <> '' ) THEN
     SET @where1 = CONCAT(@where1, ' and family_visit.id = ' , FamilyVisit_ID );
     END IF;
if (VisitName <> '' ) THEN
     SET @where1 = CONCAT(@where1, ' and family_visit.visit_name LIKE ''' , VisitName , '%''');
     END IF;
 
SET @sqlmarks = ' CREATE TABLE IF NOT EXISTS tmarks
select 
 `precalculated_marks`.`Family_ID` AS `Family_ID`
,`precalculated_marks`.`Family_Code` AS `Family_Code`

,`precalculated_marks`.`Visit_ID` AS `Visit_ID`
,`precalculated_marks`.`visit_name` AS `Visit_Name`

,`precalculated_marks`.`Parish` AS `Parish`
,`precalculated_marks`.`Num_of_Members` AS `Num_of_Members`
,`precalculated_marks`.`Num_of_WithDesies` AS `Num_of_WithDesies`
,`precalculated_marks`.`WithDesies_Mark` AS `WithDesies_Mark`
,`precalculated_marks`.`Num_of_WithFatalorDisability` AS `Num_of_WithFatalorDisability`
,`precalculated_marks`.`WithFatalorDisability_Mark` AS `WithFatalorDisability_Mark`
,`precalculated_marks`.`isMedical_Value` AS `isMedical_Value`
,`precalculated_marks`.`isMedical_Box` AS `isMedical_Box`
,`precalculated_marks`.`Medical_Aid_Mark` AS `Medical_Aid_Mark`

,((case 
	when (`precalculated_marks`.`WithDesies_Mark` > `precalculated_marks`.`WithFatalorDisability_Mark`) then `precalculated_marks`.`WithDesies_Mark` 
	else `precalculated_marks`.`WithFatalorDisability_Mark` end) 
	+ `precalculated_marks`.`Medical_Aid_Mark`) AS `Helth_Max_Need_Mark`
	
,`precalculated_marks`.`Food_Avg` AS `Food_Avg`
,`precalculated_marks`.`Food_Avg_Mark` AS `Food_Avg_Mark`
,`precalculated_marks`.`isFood_Basket` AS `isFood_Basket`
,`precalculated_marks`.`Food_Basket_Aidperiod` AS `Food_Basket_Aidperiod`
,`precalculated_marks`.`Food_Basket_Mark` AS `Food_Basket_Mark`
,`precalculated_marks`.`isMeal` AS `isMeal`
,`precalculated_marks`.`Meal_Mark` AS `Meal_Mark`

,((`precalculated_marks`.`Food_Avg_Mark` 
	+ `precalculated_marks`.`Food_Basket_Mark`) 
	+ `precalculated_marks`.`Meal_Mark`) AS `Food_Need_Mark`
	
,`precalculated_marks`.`Num_of_Workers` AS `Num_of_Workers`
,`precalculated_marks`.`Workers_Mark` AS `Workers_Mark`
,`precalculated_marks`.`WorkType_Avg_Mark` AS `WorkType_Avg_Mark`
,(`precalculated_marks`.`Workers_Mark` 
	+ `precalculated_marks`.`WorkType_Avg_Mark`) AS `Work_Need_Mark`
	
,`precalculated_marks`.`Num_of_Educated` AS `Num_of_Educated`
,`precalculated_marks`.`Educated_Mark` AS `Educated_Mark`
,`precalculated_marks`.`Num_of_Students` AS `Num_of_Students`
,`precalculated_marks`.`Students_Mark` AS `Students_Mark`
,`precalculated_marks`.`Num_of_PuplicSchools` AS `Num_of_PuplicSchools`
,`precalculated_marks`.`PuplicSchools_Students_Mark` AS `PuplicSchools_Students_Mark`
,`precalculated_marks`.`Num_of_PrivateSchools` AS `Num_of_PrivateSchools`
,`precalculated_marks`.`PrivateSchools_Students_Mark` AS `PrivateSchools_Students_Mark`

,round(((((`precalculated_marks`.`Educated_Mark` 
	+ `precalculated_marks`.`Students_Mark`) 
	+ `precalculated_marks`.`PuplicSchools_Students_Mark`) 
	+ `precalculated_marks`.`PrivateSchools_Students_Mark`) / 4),4) AS `Education_Avg_Need_Mark`
	
,`precalculated_marks`.`Home_Type` AS `Home_Type`
,`precalculated_marks`.`Num_of_Heirs` AS `Num_of_Heirs`
,`precalculated_marks`.`Home_Type_Mark` AS `Home_Type_Mark`
,`precalculated_marks`.`Num_of_Rooms` AS `Num_of_Rooms`
,`precalculated_marks`.`Rooms_Mark` AS `Rooms_Mark`

,round(((`precalculated_marks`.`Home_Type_Mark` 
	+ `precalculated_marks`.`Rooms_Mark`) / 2),4) AS `HomeType_Avg_Mark`
,`precalculated_marks`.`Refrigerator` AS `Refrigerator`
,`precalculated_marks`.`Refrigerator_Mark` AS `Refrigerator_Mark`
,`precalculated_marks`.`Washing_Machine` AS `Washing_Machine`
,`precalculated_marks`.`Washing_Machine_Mark` AS `Washing_Machine_Mark`
,`precalculated_marks`.`Oven` AS `Oven`,`precalculated_marks`.`Oven_Mark` AS `Oven_Mark`
,`precalculated_marks`.`Num_of_ConditioningDevices` AS `Num_of_ConditioningDevices`
,`precalculated_marks`.`ConditioningDevices_Mark` AS `ConditioningDevices_Mark`

,round((((((`precalculated_marks`.`Refrigerator_Mark` 
	+ `precalculated_marks`.`Washing_Machine_Mark`) 
	+ `precalculated_marks`.`Oven_Mark`) / 3) 
	+ `precalculated_marks`.`ConditioningDevices_Mark`) / 2),4) AS `ElectricalAppliences_Avg_Mark`
	
,`precalculated_marks`.`Beds` AS `Beds`
,`precalculated_marks`.`Beds_Mark` AS `Beds_Mark`
,`precalculated_marks`.`livingroom` AS `livingroom`
,`precalculated_marks`.`livingroom_Mark` AS `livingroom_Mark`

,round(((`precalculated_marks`.`Beds_Mark` 
	+ `precalculated_marks`.`livingroom_Mark`) / 2),4) AS `Beds_livingroom_Avg_Mark`
	
,`precalculated_marks`.`Humidity` AS `Humidity`
,`precalculated_marks`.`Humidity_Mark` AS `Humidity_Mark`
,`precalculated_marks`.`Broken_Windows` AS `Broken_Windows`
,`precalculated_marks`.`Broken_Windows_Mark` AS `Broken_Windows_Mark`
,`precalculated_marks`.`Broken_walls` AS `Broken_walls`
,`precalculated_marks`.`Broken_walls_Mark` AS `Broken_walls_Mark`
,`precalculated_marks`.`Bad_Elec` AS `Bad_Elec`
,`precalculated_marks`.`Bad_Elec_Mark` AS `Bad_Elec_Mark`
,`precalculated_marks`.`Bad_Water` AS `Bad_Water`
,`precalculated_marks`.`Bad_Water_Mark` AS `Bad_Water_Mark`

,round((((((`precalculated_marks`.`Humidity_Mark` 
	+ `precalculated_marks`.`Broken_Windows_Mark`) 
	+ `precalculated_marks`.`Broken_walls_Mark`) 
	+ `precalculated_marks`.`Bad_Elec_Mark`) 
	+ `precalculated_marks`.`Bad_Water_Mark`) / 5),4) AS `LivingConditions_Avg_Mark`
	
,`precalculated_marks`.`isSelling_House_Appliances` AS `isSelling_House_Appliances`
,`precalculated_marks`.`isMain_House_Appliances` AS `isMain_House_Appliances`
,`precalculated_marks`.`Selling_Main_House_Appliances_Mark` AS `Selling_Main_House_Appliances_Mark`
,`precalculated_marks`.`isUnwanted_House_Appliances` AS `isUnwanted_House_Appliances`
,`precalculated_marks`.`Selling_Unwanted_House_Appliances_Mark` AS `Selling_Unwanted_House_Appliances_Mark`

,round((case 
	when (`precalculated_marks`.`Selling_Main_House_Appliances_Mark` > `precalculated_marks`.`Selling_Unwanted_House_Appliances_Mark`) then `precalculated_marks`.`Selling_Main_House_Appliances_Mark` 
	else `precalculated_marks`.`Selling_Unwanted_House_Appliances_Mark` end),4) AS `SellingHouseAppliances_Avg_Mark`
	
,`precalculated_marks`.`Num_of_Cars` AS `Num_of_Cars`
,`precalculated_marks`.`Cars_Mark` AS `Cars_Mark`
,`precalculated_marks`.`Num_of_Houses` AS `Num_of_Houses`
,`precalculated_marks`.`Houses_Mark` AS `Houses_Mark`
,`precalculated_marks`.`Num_of_Workplaces` AS `Num_of_Workplaces`
,`precalculated_marks`.`Workplaces_Mark` AS `Workplaces_Mark`
,`precalculated_marks`.`Num_of_Lands` AS `Num_of_Lands`
,`precalculated_marks`.`Lands_Mark` AS `Lands_Mark`
,`precalculated_marks`.`Num_of_Factories` AS `Num_of_Factories`
,`precalculated_marks`.`Factories_Mark` AS `Factories_Mark`

,round((((((`precalculated_marks`.`Cars_Mark` 
	+ `precalculated_marks`.`Houses_Mark`) 
	+ `precalculated_marks`.`Num_of_Workplaces`) 
	+ `precalculated_marks`.`Lands_Mark`) 
	+ `precalculated_marks`.`Factories_Mark`) / 5),4) AS `RealAssets_Avg_Mark`
	
,round(((((((round(((`precalculated_marks`.`Home_Type_Mark` 
	+ `precalculated_marks`.`Rooms_Mark`) / 2),4) 
	+ round((((((`precalculated_marks`.`Refrigerator_Mark` 
	+ `precalculated_marks`.`Washing_Machine_Mark`) 
	+ `precalculated_marks`.`Oven_Mark`) / 3) 
	+ `precalculated_marks`.`ConditioningDevices_Mark`) / 2),4)) 
	+ round(((`precalculated_marks`.`Beds_Mark` + `precalculated_marks`.`livingroom_Mark`) / 2),4)) 
	+ round((((((`precalculated_marks`.`Humidity_Mark` 
	+ `precalculated_marks`.`Broken_Windows_Mark`) 
	+ `precalculated_marks`.`Broken_walls_Mark`) + `precalculated_marks`.`Bad_Elec_Mark`) 
	+ `precalculated_marks`.`Bad_Water_Mark`) / 5),4)) 
	+ round((case 
		when (`precalculated_marks`.`Selling_Main_House_Appliances_Mark` > `precalculated_marks`.`Selling_Unwanted_House_Appliances_Mark`) then `precalculated_marks`.`Selling_Main_House_Appliances_Mark` 
		else `precalculated_marks`.`Selling_Unwanted_House_Appliances_Mark` end),4)) 
	+ round((((((`precalculated_marks`.`Cars_Mark` + `precalculated_marks`.`Houses_Mark`) 
	+ `precalculated_marks`.`Num_of_Workplaces`) + `precalculated_marks`.`Lands_Mark`) 
	+ `precalculated_marks`.`Factories_Mark`) / 5),4)) / 6),4) AS `Living_Avg_Need_Mark`
	
,`precalculated_marks`.`Total_Income` AS `Total_Income`
,`precalculated_marks`.`Total_Expenses` AS `Total_Expenses`
,`precalculated_marks`.`I/E_Mark` AS `I/E_Mark`,`precalculated_marks`.`Saving` AS `Saving`
,`precalculated_marks`.`Saving_Mark` AS `Saving_Mark`
,(`precalculated_marks`.`I/E_Mark` + `precalculated_marks`.`Saving_Mark`) AS `Financial_Need_Mark`

,`precalculated_marks`.`isSolar_Power` AS `isSolar_Power`
,`precalculated_marks`.`Solar_Power_Mark` AS `Solar_Power_Mark`
,`precalculated_marks`.`isBattery` AS `isBattery`
,`precalculated_marks`.`Battery_Mark` AS `Battery_Mark`
,`precalculated_marks`.`isAmps` AS `isAmps`
,`precalculated_marks`.`Num_of_Amps` AS `Num_of_Amps`
,`precalculated_marks`.`Amps_Mark` AS `Amps_Mark`
,`precalculated_marks`.`isElectricity` AS `isElectricity`
,`precalculated_marks`.`Electricity_Mark` AS `Electricity_Mark`
,(case 
	when (`precalculated_marks`.`isSolar_Power` = 1) then 0 
	else round(((((`precalculated_marks`.`Solar_Power_Mark` + `precalculated_marks`.`Battery_Mark`)
		+ `precalculated_marks`.`Amps_Mark`) 
		+ `precalculated_marks`.`Electricity_Mark`) / 4),4) end) AS `Energy_Avg_Need_Mark`
		
,`precalculated_marks`.`Num_of_Lazy` AS `Num_of_Lazy`
,`precalculated_marks`.`Lazy_Mark` AS `Lazy_Mark`
,`precalculated_marks`.`ReceiverAge` AS `ReceiverAge`
,`precalculated_marks`.`Husband/Wife_Age` AS `Husband/Wife_Age`
,`precalculated_marks`.`Young_Mark` AS `Young_Mark`

,round(((((((((((((((case 
	when (`precalculated_marks`.`WithDesies_Mark` > `precalculated_marks`.`WithFatalorDisability_Mark`) then `precalculated_marks`.`WithDesies_Mark` 
	else `precalculated_marks`.`WithFatalorDisability_Mark` end) 
		+ `precalculated_marks`.`Medical_Aid_Mark`) + `precalculated_marks`.`Food_Avg_Mark`) 
		+ `precalculated_marks`.`Food_Basket_Mark`) + `precalculated_marks`.`Meal_Mark`) 
		+ `precalculated_marks`.`Workers_Mark`) + `precalculated_marks`.`WorkType_Avg_Mark`) 
		+ round(((((`precalculated_marks`.`Educated_Mark` + `precalculated_marks`.`Students_Mark`) 
		+ `precalculated_marks`.`PuplicSchools_Students_Mark`) + `precalculated_marks`.`PrivateSchools_Students_Mark`) / 4),4)) 
		+ round(((((((round(((`precalculated_marks`.`Home_Type_Mark` + `precalculated_marks`.`Rooms_Mark`) / 2),4) 
		+ round((((((`precalculated_marks`.`Refrigerator_Mark` + `precalculated_marks`.`Washing_Machine_Mark`) 
		+ `precalculated_marks`.`Oven_Mark`) / 3) + `precalculated_marks`.`ConditioningDevices_Mark`) / 2),4)) 
		+ round(((`precalculated_marks`.`Beds_Mark` + `precalculated_marks`.`livingroom_Mark`) / 2),4)) 
		+ round((((((`precalculated_marks`.`Humidity_Mark` + `precalculated_marks`.`Broken_Windows_Mark`) 
		+ `precalculated_marks`.`Broken_walls_Mark`) + `precalculated_marks`.`Bad_Elec_Mark`) 
		+ `precalculated_marks`.`Bad_Water_Mark`) / 5),4)) 
		+ round((case 
			when (`precalculated_marks`.`Selling_Main_House_Appliances_Mark` > `precalculated_marks`.`Selling_Unwanted_House_Appliances_Mark`) then `precalculated_marks`.`Selling_Main_House_Appliances_Mark` 
			else `precalculated_marks`.`Selling_Unwanted_House_Appliances_Mark` end),4)) 
				+ round((((((`precalculated_marks`.`Cars_Mark` + `precalculated_marks`.`Houses_Mark`) 
				+ `precalculated_marks`.`Num_of_Workplaces`) + `precalculated_marks`.`Lands_Mark`) 
				+ `precalculated_marks`.`Factories_Mark`) / 5),4)) / 6),4)) + `precalculated_marks`.`I/E_Mark`) 
				+ `precalculated_marks`.`Saving_Mark`) + (case when (`precalculated_marks`.`isSolar_Power` = 1) then 0 
			else round(((((`precalculated_marks`.`Solar_Power_Mark` 
				+ `precalculated_marks`.`Battery_Mark`) + `precalculated_marks`.`Amps_Mark`) 
				+ `precalculated_marks`.`Electricity_Mark`) / 4),4) end)) / 7) 
				+ ((`precalculated_marks`.`Lazy_Mark` + `precalculated_marks`.`Young_Mark`) / 2)),4) 
				
AS `Final_Mark` 
from t23 `precalculated_marks`;
 ';

 prepare stmt from @sqlmarks;
 execute stmt;

SET @sqlmarks = NULL;


 
END ;;

CREATE  PROCEDURE `Financial_Report`(IN `Distribution_ID` INT(11), IN `PerGroup` INT)
BEGIN

SET @sql1 = NULL;
SET @sql2 = NULL;
SET @sql3 = NULL;
SET @sql4 = NULL;
SET @sql5 = NULL;
SET @sql6 = NULL;
SET @sql7 = NULL;
SET @Max_Members = NULL;
SET @Insert_TO = NULL;

DROP TABLE IF EXISTS t1;
DROP TABLE if EXISTS t2;

SELECT MAX(segmentsgroup_details.NumberOfMembers) INTO @Max_Members 
FROM segmentsgroup_details 
LEFT JOIN segmentsgroup ON segmentsgroup_details.segmentsgroup_id = segmentsgroup.id 
LEFT JOIN distribution ON distribution.segmentsgroup_id = segmentsgroup.id 
WHERE distribution.id  = Distribution_ID;

SELECT GROUP_CONCAT('`',segmentsgroup_details.NumberOfMembers,'`') INTO @Insert_TO 
FROM segmentsgroup_details 
LEFT JOIN segmentsgroup ON segmentsgroup_details.segmentsgroup_id = segmentsgroup.id 
LEFT JOIN distribution ON distribution.segmentsgroup_id = segmentsgroup.id 
WHERE distribution.id  = Distribution_ID;

CREATE TABLE t1
SELECT partner_donor.id
, partner.id as 'Partner_ID'
, partnergroups.id as 'Group_ID'
, partnergroups.name as 'Partner_Group'
, partner.name
, segmentsgroup_details.NumberOfMembers
,
CASE WHEN segmentsgroup_details.NumberOfMembers < @Max_Members THEN 
	(SELECT COUNT(signature_list.family_id) 
	FROM signature_list 
	LEFT JOIN partner_distribution ON signature_list.partner_distribution_id = partner_distribution.id
	WHERE signature_list.NumberOfBeneficiaries = segmentsgroup_details.NumberOfMembers 
	AND partner_distribution.partner_donor_id = partner_donor.id  
	AND signature_list.RecievedMoney = '1' 
	AND partner_distribution.distribution_id = Distribution_ID)

WHEN segmentsgroup_details.NumberOfMembers >= @Max_Members THEN
	(SELECT COUNT(signature_list.family_id) 
	FROM signature_list 
	LEFT JOIN partner_distribution ON signature_list.partner_distribution_id = partner_distribution.id
	WHERE signature_list.NumberOfBeneficiaries >= segmentsgroup_details.NumberOfMembers 
	AND partner_distribution.partner_donor_id = partner_donor.id  
	AND signature_list.RecievedMoney = '1' 
	AND partner_distribution.distribution_id = Distribution_ID) 
	END AS 'NumOfFamilies',

CASE WHEN segmentsgroup_details.NumberOfMembers < @Max_Members THEN 
	(SELECT COUNT(signature_list.family_id) 
	FROM signature_list 
	LEFT JOIN partner_distribution ON signature_list.partner_distribution_id = partner_distribution.id 
	LEFT JOIN partner_donor on partner_donor.id = partner_distribution.partner_donor_id 
	LEFT JOIN partner on partner.id = partner_donor.partner_id 
	LEFT JOIN partnergroups ON partnergroups.id = partner.partnergroup_id 
	WHERE signature_list.NumberOfBeneficiaries = segmentsgroup_details.NumberOfMembers 
	AND partnergroups.id = Group_ID 
	AND signature_list.RecievedMoney = '1' 
	AND partner_distribution.distribution_id = Distribution_ID)

WHEN segmentsgroup_details.NumberOfMembers >= @Max_Members THEN
 (SELECT COUNT(signature_list.family_id) 
 FROM signature_list 
 LEFT JOIN partner_distribution ON signature_list.partner_distribution_id = partner_distribution.id
 LEFT JOIN partner_donor on partner_donor.id = partner_distribution.partner_donor_id 
 LEFT JOIN partner on partner.id = partner_donor.partner_id 
 LEFT JOIN partnergroups ON partnergroups.id = partner.partnergroup_id 
 WHERE signature_list.NumberOfBeneficiaries >= segmentsgroup_details.NumberOfMembers 
 AND partnergroups.id = Group_ID 
 AND signature_list.RecievedMoney = '1' 
 AND partner_distribution.distribution_id = Distribution_ID) 
 END AS 'NumOfFamiliesPerGroup',

segmentsgroup_details.amount,

CASE WHEN segmentsgroup_details.NumberOfMembers < @Max_Members THEN
 (SELECT COUNT(signature_list.family_id) 
 FROM signature_list 
 LEFT JOIN partner_distribution ON signature_list.partner_distribution_id = partner_distribution.id 
 WHERE signature_list.NumberOfBeneficiaries = segmentsgroup_details.NumberOfMembers  
 AND signature_list.RecievedMoney = '1' 
 AND partner_distribution.distribution_id = Distribution_ID)

WHEN segmentsgroup_details.NumberOfMembers >= @Max_Members THEN 
(SELECT COUNT(signature_list.family_id) 
FROM signature_list 
LEFT JOIN partner_distribution ON signature_list.partner_distribution_id = partner_distribution.id 
WHERE signature_list.NumberOfBeneficiaries >= segmentsgroup_details.NumberOfMembers  
AND signature_list.RecievedMoney = '1' 
AND partner_distribution.distribution_id = Distribution_ID) 
END AS 'SumOfFamilies',

CASE WHEN segmentsgroup_details.NumberOfMembers < @Max_Members THEN 
(SELECT COUNT(signature_list.family_id) * segmentsgroup_details.amount 
FROM signature_list 
LEFT JOIN partner_distribution ON signature_list.partner_distribution_id = partner_distribution.id 
WHERE signature_list.NumberOfBeneficiaries = segmentsgroup_details.NumberOfMembers 
AND signature_list.RecievedMoney = '1' 
AND partner_distribution.distribution_id = Distribution_ID)

WHEN segmentsgroup_details.NumberOfMembers >= @Max_Members THEN 
(SELECT COUNT(signature_list.family_id) * segmentsgroup_details.amount 
FROM signature_list 
LEFT JOIN partner_distribution ON signature_list.partner_distribution_id = partner_distribution.id 
WHERE signature_list.NumberOfBeneficiaries >= segmentsgroup_details.NumberOfMembers  
AND signature_list.RecievedMoney = '1' 
AND partner_distribution.distribution_id = Distribution_ID) 
END AS 'TotalAmount',

CASE WHEN segmentsgroup_details.NumberOfMembers < @Max_Members THEN 
	(SELECT (COUNT(signature_list.family_id) * segmentsgroup_details.amount) / distribution.rate 
	FROM signature_list 
	LEFT JOIN partner_distribution ON signature_list.partner_distribution_id = partner_distribution.id 
	WHERE signature_list.NumberOfBeneficiaries = segmentsgroup_details.NumberOfMembers  
	AND signature_list.RecievedMoney = '1' 
	AND partner_distribution.distribution_id = Distribution_ID)

WHEN segmentsgroup_details.NumberOfMembers >= @Max_Members THEN 
	(SELECT (COUNT(signature_list.family_id) * segmentsgroup_details.amount) / distribution.rate 
	FROM signature_list 
	LEFT JOIN partner_distribution ON signature_list.partner_distribution_id = partner_distribution.id 
	WHERE signature_list.NumberOfBeneficiaries >= segmentsgroup_details.NumberOfMembers  
	AND signature_list.RecievedMoney = '1' 
	AND partner_distribution.distribution_id = Distribution_ID) 
	END AS 'TotalAmount_$',

CASE WHEN segmentsgroup_details.NumberOfMembers < @Max_Members THEN 
	(SELECT COUNT(signature_list.family_id) * segmentsgroup_details.amount 
	 FROM signature_list 
	 LEFT JOIN partner_distribution ON signature_list.partner_distribution_id = partner_distribution.id 
 
	 LEFT JOIN partner_donor on partner_donor.id = partner_distribution.partner_donor_id 
	 LEFT JOIN partner on partner.id = partner_donor.partner_id 
	 LEFT JOIN partnergroups ON partnergroups.id = partner.partnergroup_id 
	 
	 WHERE signature_list.NumberOfBeneficiaries = segmentsgroup_details.NumberOfMembers 
	 AND partner_distribution.partner_donor_id = partner_donor.id  
	 AND signature_list.RecievedMoney = '1' 
	 AND partner_distribution.distribution_id = Distribution_ID)

WHEN segmentsgroup_details.NumberOfMembers >= @Max_Members THEN 
	(SELECT COUNT(signature_list.family_id) * segmentsgroup_details.amount 
	 FROM signature_list 
	 LEFT JOIN partner_distribution ON signature_list.partner_distribution_id = partner_distribution.id 
	 
	 LEFT JOIN partner_donor on partner_donor.id = partner_distribution.partner_donor_id 
	 LEFT JOIN partner on partner.id = partner_donor.partner_id 
	 LEFT JOIN partnergroups ON partnergroups.id = partner.partnergroup_id 
	 
	 WHERE signature_list.NumberOfBeneficiaries >= segmentsgroup_details.NumberOfMembers 
	 AND partner_distribution.partner_donor_id = partner_donor.id  
	 AND signature_list.RecievedMoney = '1' 
	 AND partner_distribution.distribution_id= Distribution_ID) 
	 END AS 'PerMembersAmount',

CASE WHEN segmentsgroup_details.NumberOfMembers < @Max_Members THEN 
	(SELECT COUNT(signature_list.family_id) * segmentsgroup_details.amount 
	 FROM signature_list 
	 LEFT JOIN partner_distribution ON signature_list.partner_distribution_id = partner_distribution.id 
	 
	 LEFT JOIN partner_donor on partner_donor.id = partner_distribution.partner_donor_id 
	 LEFT JOIN partner on partner.id = partner_donor.partner_id 
	 LEFT JOIN partnergroups ON partnergroups.id = partner.partnergroup_id 
	 
	 WHERE signature_list.NumberOfBeneficiaries = segmentsgroup_details.NumberOfMembers 
	 AND partnergroups.id = Group_ID 
	 AND partner_distribution.partner_donor_id = partner_donor.id  
	 AND signature_list.RecievedMoney = '1' 
	 AND partner_distribution.distribution_id = Distribution_ID)

WHEN segmentsgroup_details.NumberOfMembers >= @Max_Members THEN (
	 SELECT COUNT(signature_list.family_id) * segmentsgroup_details.amount 
	 FROM signature_list 
	 LEFT JOIN partner_distribution ON signature_list.partner_distribution_id = partner_distribution.id 
	 
	 LEFT JOIN partner_donor on partner_donor.id = partner_distribution.partner_donor_id 
	 LEFT JOIN partner on partner.id = partner_donor.partner_id 
	 LEFT JOIN partnergroups ON partnergroups.id = partner.partnergroup_id 
	 
	 WHERE signature_list.NumberOfBeneficiaries >= segmentsgroup_details.NumberOfMembers 
	 AND partner_distribution.partner_donor_id = partner_donor.id  
	 AND partnergroups.id = Group_ID  AND signature_list.RecievedMoney = '1' 
	 AND partner_distribution.distribution_id = Distribution_ID) END AS 'PerGroupMembersAmount'

FROM partner_donor
LEFT JOIN partner on partner.id = partner_donor.partner_id
LEFT JOIN partnergroups ON partner.partnergroup_id = partnergroups.id 
LEFT JOIN partner_distribution on partner_distribution.partner_donor_id = partner_donor.id
LEFT JOIN distribution on partner_distribution.distribution_id = distribution.id 
LEFT JOIN segmentsgroup on distribution.segmentsgroup_id = segmentsgroup.id 
LEFT JOIN segmentsgroup_details ON segmentsgroup_details.segmentsgroup_id = segmentsgroup.id 
LEFT JOIN signature_list ON signature_list.partner_distribution_id = partner_distribution.id

WHERE distribution.id =  Distribution_ID  
AND partner_distribution.recievedmoneyapproved = '1' 
AND signature_list.RecievedMoney = '1' 
GROUP BY partner_donor.id, segmentsgroup_details.id;

if (PerGroup = 1) then

SELECT GROUP_CONCAT(DISTINCT CONCAT('MAX(CASE WHEN t1.NumberOfMembers = ''',segmentsgroup_details.NumberOfMembers,''' THEN\r\n CONVERT(t1.NumOfFamiliesPerGroup, CHAR) END) AS ''', segmentsgroup_details.NumberOfMembers,'''')) INTO @sql1 FROM distribution LEFT JOIN segmentsgroup ON distribution.segmentsgroup_id = segmentsgroup.id LEFT JOIN segmentsgroup_details ON segmentsgroup_details.segmentsgroup_id = segmentsgroup.id WHERE distribution.id = Distribution_ID ORDER BY segmentsgroup_details.id;

ELSEIF (PerGroup = 0) then

SELECT GROUP_CONCAT(DISTINCT CONCAT('MAX(CASE WHEN t1.NumberOfMembers = ''',segmentsgroup_details.NumberOfMembers,''' THEN\r\n CONVERT(t1.NumOfFamilies, CHAR) END) AS ''', segmentsgroup_details.NumberOfMembers,'''')) INTO @sql1 FROM distribution LEFT JOIN segmentsgroup ON distribution.segmentsgroup_id = segmentsgroup.id LEFT JOIN segmentsgroup_details ON segmentsgroup_details.segmentsgroup_id = segmentsgroup.id WHERE distribution.id = Distribution_ID ORDER BY segmentsgroup_details.id;

END IF;

SELECT GROUP_CONCAT(DISTINCT CONCAT('MAX(CASE WHEN t1.NumberOfMembers = ''',segmentsgroup_details.NumberOfMembers,''' THEN\r\n t1.SumOfFamilies END) AS ''', segmentsgroup_details.NumberOfMembers,'''')) INTO @sql2 FROM distribution LEFT JOIN segmentsgroup ON distribution.segmentsgroup_id = segmentsgroup.id LEFT JOIN segmentsgroup_details ON segmentsgroup_details.segmentsgroup_id = segmentsgroup.id WHERE distribution.id = Distribution_ID ORDER BY segmentsgroup_details.id;

SELECT GROUP_CONCAT(DISTINCT CONCAT('MAX(CASE WHEN t1.NumberOfMembers = ''',segmentsgroup_details.NumberOfMembers,''' THEN\r\n t1.amount END) AS ''', segmentsgroup_details.NumberOfMembers,'''')) INTO @sql3 FROM distribution LEFT JOIN segmentsgroup ON distribution.segmentsgroup_id = segmentsgroup.id LEFT JOIN segmentsgroup_details ON segmentsgroup_details.segmentsgroup_id = segmentsgroup.id WHERE distribution.id = Distribution_ID ORDER BY segmentsgroup_details.id;

SELECT GROUP_CONCAT(DISTINCT CONCAT('MAX(CASE WHEN t1.NumberOfMembers = ''',segmentsgroup_details.NumberOfMembers,''' THEN\r\n t1.TotalAmount END) AS ''', segmentsgroup_details.NumberOfMembers,'''')) INTO @sql4 FROM distribution LEFT JOIN segmentsgroup ON distribution.segmentsgroup_id = segmentsgroup.id LEFT JOIN segmentsgroup_details ON segmentsgroup_details.segmentsgroup_id = segmentsgroup.id WHERE distribution.id = Distribution_ID ORDER BY segmentsgroup_details.id;

SELECT GROUP_CONCAT(DISTINCT CONCAT('MAX(CASE WHEN t1.NumberOfMembers = ''',segmentsgroup_details.NumberOfMembers,''' THEN\r\n t1.TotalAmount_$ END) AS ''', segmentsgroup_details.NumberOfMembers,'''')) INTO @sql5 FROM distribution LEFT JOIN segmentsgroup ON distribution.segmentsgroup_id = segmentsgroup.id LEFT JOIN segmentsgroup_details ON segmentsgroup_details.segmentsgroup_id = segmentsgroup.id WHERE distribution.id = Distribution_ID ORDER BY segmentsgroup_details.id;

if (PerGroup = 1) THEN

SELECT GROUP_CONCAT(DISTINCT CONCAT('MAX(CASE WHEN t1.NumberOfMembers = ''',segmentsgroup_details.NumberOfMembers,''' THEN\r\n t1.PerGroupMembersAmount END) AS ''', segmentsgroup_details.NumberOfMembers,'''')) INTO @sql6 FROM distribution LEFT JOIN segmentsgroup ON distribution.segmentsgroup_id = segmentsgroup.id LEFT JOIN segmentsgroup_details ON segmentsgroup_details.segmentsgroup_id = segmentsgroup.id WHERE distribution.id = Distribution_ID ORDER BY segmentsgroup_details.id;

ELSEIF (PerGroup = 0) THEN

SELECT GROUP_CONCAT(DISTINCT CONCAT('MAX(CASE WHEN t1.NumberOfMembers = ''',segmentsgroup_details.NumberOfMembers,''' THEN\r\n t1.PerMembersAmount END) AS ''', segmentsgroup_details.NumberOfMembers,'''')) INTO @sql6 FROM distribution LEFT JOIN segmentsgroup ON distribution.segmentsgroup_id = segmentsgroup.id LEFT JOIN segmentsgroup_details ON segmentsgroup_details.segmentsgroup_id = segmentsgroup.id WHERE distribution.id = Distribution_ID ORDER BY segmentsgroup_details.id;

END IF;

if (PerGroup = 1) THEN

SET @sql1 = CONCAT('CREATE TABLE t2 SELECT 
    t1.Partner_Group AS ''Group Name''
  , GROUP_CONCAT(DISTINCT(t1.name)) AS ''PARTNER'', ', @sql1, '
  , CONVERT(SUM(t1.NumOfFamilies), CHAR) AS ''TOTAL'' 
  from t1 
  GROUP BY t1.Group_id 
  ORDER BY t1.id; ');

ELSEIF (PerGroup = 0) THEN

SET @sql1 = CONCAT('CREATE TABLE t2 SELECT
	t1.Partner_Group AS ''Group Name''
	, t1.name AS ''PARTNER'', ', @sql1, '
	, CONVERT(SUM(t1.NumOfFamilies), CHAR) AS ''TOTAL'' 
	from t1 
	GROUP BY t1.id 
	ORDER BY t1.id; ');

END IF;

SET @sql2 = CONCAT('INSERT INTO t2 (`Group Name`,PARTNER,',@Insert_TO,',TOTAL) SELECT '''', ''مجموع عدد العائلات'', ',@sql2,', SUM(t1.NumOfFamilies) AS ''المجموع'' from t1;');

SET @sql3 = CONCAT('INSERT INTO t2 (`Group Name`,PARTNER,',@Insert_TO,',TOTAL) SELECT '''', ''المبالغ حسب الشرائح'', ',@sql3,', '''' from t1;');

SET @sql4 = CONCAT('INSERT INTO t2 (`Group Name`,PARTNER,',@Insert_TO,',TOTAL) SELECT '''', ''مجموع المبالغ'', ',@sql4,', (SELECT DISTINCT(SUM(t1.TotalAmount)) AS ''المجموع'' FROM t1 GROUP BY t1.id) from t1;');

SET @sql5 = CONCAT('INSERT INTO t2 (`Group Name`,PARTNER,',@Insert_TO,',TOTAL) SELECT '''', ''مجموع المبالغ $'', ',@sql5,', (SELECT DISTINCT(SUM(t1.TotalAmount_$)) AS ''المجموع $'' FROM t1 GROUP BY t1.id) from t1;');

if (PerGroup = 1) THEN

SET @sql6 = CONCAT('SELECT t1.Partner_Group AS ''Group Name''
 , GROUP_CONCAT(DISTINCT(t1.name)) AS ''PARTNER'',', @sql6 , ' 
 , SUM(t1.PerMembersAmount) as ''المجموع''
 , SUM(t1.PerMembersAmount) / (SELECT distribution.rate FROM distribution WHERE distribution.id = ',Distribution_ID,') as ''المجموع $''
 , (SELECT SUM(partner_distribution.admincost) 
 
 FROM partner_distribution 
 left JOIN partner_donor on partner_donor.id = partner_distribution.partner_donor_id 
 left join partner on partner.id = partner_donor.partner_id 
 
 WHERE partner.partnergroup_id = t1.Group_ID 
 and partner_distribution.distribution_id = ',Distribution_ID,') as ''ADMIN COST'' 
 FROM t1 
 GROUP BY t1.Group_ID;');

ELSEIF (PerGroup = 0) THEN

SET @sql6 = CONCAT('SELECT t1.Partner_Group AS ''Group Name'', t1.name AS ''PARTNER'',', @sql6 , ' , SUM(t1.PerMembersAmount) as ''المجموع'', SUM(t1.PerMembersAmount) / (SELECT distribution.rate FROM distribution WHERE distribution.id = ',Distribution_ID,') as ''المجموع $'', (SELECT partner_distribution.admincost FROM partner_distribution WHERE partner_distribution.partner_donor_id = t1.id and partner_distribution.distribution_id = ',Distribution_ID,') as ''ADMIN COST'' FROM t1 GROUP BY t1.id;');

END IF;

SET @sql7 = 'SELECT * FROM t2';


PREPARE stmt FROM @sql1;
EXECUTE stmt;

PREPARE stmt FROM @sql2;
EXECUTE stmt;

PREPARE stmt FROM @sql3;
EXECUTE stmt;

PREPARE stmt FROM @sql4;
EXECUTE stmt;

PREPARE stmt FROM @sql5;
EXECUTE stmt;

PREPARE stmt FROM @sql6;
EXECUTE stmt;

PREPARE stmt FROM @sql7;
EXECUTE stmt;

SET @sql1 = NULL;
SET @sql2 = NULL;
SET @sql3 = NULL;
SET @sql4 = NULL;
SET @sql5 = NULL;
SET @sql6 = NULL;
SET @sql7 = NULL;
SET @Max_Members = NULL;
SET @Insert_TO = NULL;

DROP TABLE IF EXISTS t1;
DROP TABLE if EXISTS t2;

END ;;

CREATE  PROCEDURE `Member_AgeGender`(
    IN `VisitName` VARCHAR(100),
    IN `Donor_ID` INT(11),
    IN `Partner_ID` INT(11),
    IN `IsSolar` INT(11),
    IN `SolarDonor_ID` INT(11),
    IN `IsRenovation` INT(11),
    IN `RenovationDonor_ID` INT(11),
    IN `Distriburion_ID` INT(11)
)
BEGIN
SET SESSION group_concat_max_len = 1000000;

SET @sql1 = NULL;
SET @sql2 = NULL;
SET @sql3 = NULL;
SET @sql4 = NULL;
SET @where1 = NULL;
SET @group1 = NULL;
SET @order1 = NULL;
SET @partner_scope = '';

SELECT GROUP_CONCAT(DISTINCT
CONCAT(
'(SELECT COUNT(person.id)
   FROM person
   LEFT JOIN person_family ON person.id = person_family.person_id
   LEFT JOIN person_state ON person_state.person_id = person.id
   LEFT JOIN personstate ON person_state.personstate_id = personstate.id
   LEFT JOIN sex ON sex.id = person.sex_id
  WHERE person_family.family_id = family.id
    AND person_state.family_id = family.id
    AND person_state.current_state = ''1''
    AND LOWER(personstate.type) = LOWER(''Active'')
    AND sex.name = ''ذكر''
    AND (CASE WHEN YEAR(CURDATE()) - YEAR(person.DOB) = 0 THEN 1 ELSE YEAR(CURDATE()) - YEAR(person.DOB) END)
        BETWEEN ', agerange.min_age, ' AND ', agerange.max_age, ') AS `عدد الذكور المستفيدين ', agerange.name, '`, ',
'(SELECT COUNT(person.id)
   FROM person
   LEFT JOIN person_family ON person.id = person_family.person_id
   LEFT JOIN person_state ON person_state.person_id = person.id
   LEFT JOIN personstate ON person_state.personstate_id = personstate.id
   LEFT JOIN sex ON sex.id = person.sex_id
  WHERE person_family.family_id = family.id
    AND person_state.family_id = family.id
    AND person_state.current_state = ''1''
    AND LOWER(personstate.type) = LOWER(''Active'')
    AND sex.name = ''أنثى''
    AND (CASE WHEN YEAR(CURDATE()) - YEAR(person.DOB) = 0 THEN 1 ELSE YEAR(CURDATE()) - YEAR(person.DOB) END)
        BETWEEN ', agerange.min_age, ' AND ', agerange.max_age, ') AS `عدد الاناث المستفيدات ', agerange.name, '`'
)
ORDER BY agerange.id)
INTO @sql1
FROM agerange
WHERE agerange.name <> 'N/A';

SELECT GROUP_CONCAT(DISTINCT
CONCAT(
'(SELECT COUNT(person.id)
   FROM person
   LEFT JOIN person_family ON person.id = person_family.person_id
   LEFT JOIN person_state ON person_state.person_id = person.id
   LEFT JOIN personstate ON person_state.personstate_id = personstate.id
   LEFT JOIN sex ON sex.id = person.sex_id
  WHERE person_family.family_id = family.id
    AND person_state.family_id = family.id
    AND person_state.current_state = ''1''
    AND LOWER(personstate.type) = LOWER(''Disactive'')
    AND sex.name = ''ذكر''
    AND (CASE WHEN YEAR(CURDATE()) - YEAR(person.DOB) = 0 THEN 1 ELSE YEAR(CURDATE()) - YEAR(person.DOB) END)
        BETWEEN ', agerange.min_age, ' AND ', agerange.max_age, ') AS `عدد الذكور غير المستفيدين ', agerange.name, '`, ',
'(SELECT COUNT(person.id)
   FROM person
   LEFT JOIN person_family ON person.id = person_family.person_id
   LEFT JOIN person_state ON person_state.person_id = person.id
   LEFT JOIN personstate ON person_state.personstate_id = personstate.id
   LEFT JOIN sex ON sex.id = person.sex_id
  WHERE person_family.family_id = family.id
    AND person_state.family_id = family.id
    AND person_state.current_state = ''1''
    AND LOWER(personstate.type) = LOWER(''Disactive'')
    AND sex.name = ''أنثى''
    AND (CASE WHEN YEAR(CURDATE()) - YEAR(person.DOB) = 0 THEN 1 ELSE YEAR(CURDATE()) - YEAR(person.DOB) END)
        BETWEEN ', agerange.min_age, ' AND ', agerange.max_age, ') AS `عدد الاناث غير المستفيدات ', agerange.name, '`'
)
ORDER BY agerange.id)
INTO @sql2
FROM agerange
WHERE agerange.name <> 'N/A';

IF (Distriburion_ID > 0) THEN
    SET @partner_scope = CONCAT(
        ' AND fp_info.partner_donor_id IN (
            SELECT DISTINCT pdx.partner_donor_id
            FROM partner_distribution pdx
            WHERE pdx.distribution_id = ', Distriburion_ID, '
        )'
    );
END IF;

SET @sql3 = CONCAT(
'SELECT
    family.id AS `Family_id`,
    family.code AS `رمز العائلة`,

    (SELECT GROUP_CONCAT(DISTINCT donor_info.id ORDER BY donor_info.name SEPARATOR '','')
     FROM family_partner fp_info
     LEFT JOIN partner_donor pd_info ON pd_info.id = fp_info.partner_donor_id
     LEFT JOIN donor donor_info ON donor_info.id = pd_info.donor_id
     WHERE fp_info.family_id = family.id', @partner_scope, ') AS `Donor_id`,

    (SELECT GROUP_CONCAT(DISTINCT donor_info.name ORDER BY donor_info.name SEPARATOR '', '')
     FROM family_partner fp_info
     LEFT JOIN partner_donor pd_info ON pd_info.id = fp_info.partner_donor_id
     LEFT JOIN donor donor_info ON donor_info.id = pd_info.donor_id
     WHERE fp_info.family_id = family.id', @partner_scope, ') AS `الممول`,

    (SELECT GROUP_CONCAT(DISTINCT partner_info.id ORDER BY partner_info.name SEPARATOR '','')
     FROM family_partner fp_info
     LEFT JOIN partner_donor pd_info ON pd_info.id = fp_info.partner_donor_id
     LEFT JOIN partner partner_info ON partner_info.id = pd_info.partner_id
     WHERE fp_info.family_id = family.id', @partner_scope, ') AS `Partner_id`,

    (SELECT GROUP_CONCAT(DISTINCT partner_info.name ORDER BY partner_info.name SEPARATOR '', '')
     FROM family_partner fp_info
     LEFT JOIN partner_donor pd_info ON pd_info.id = fp_info.partner_donor_id
     LEFT JOIN partner partner_info ON partner_info.id = pd_info.partner_id
     WHERE fp_info.family_id = family.id', @partner_scope, ') AS `الشريك`,

    (SELECT GROUP_CONCAT(
            CASE fp_info.IsActive WHEN 1 THEN ''فعالة'' ELSE ''غير فعالة'' END
            ORDER BY partner_info.name SEPARATOR '', ''
        )
     FROM family_partner fp_info
     LEFT JOIN partner_donor pd_info ON pd_info.id = fp_info.partner_donor_id
     LEFT JOIN partner partner_info ON partner_info.id = pd_info.partner_id
     WHERE fp_info.family_id = family.id', @partner_scope, ') AS `الحالة`,

    (CASE family.LivingWithFamily WHEN 1 THEN ''نعم'' ELSE ''لا'' END) AS `هل تسكن مع عائلة أخرى`,

    GROUP_CONCAT(DISTINCT
        (CASE
            WHEN family_livingwith.family_id1 <> family.id THEN LivWithFamily1.code
            WHEN family_livingwith.family_id2 <> family.id THEN LivWithFamily2.code
        END)
        ORDER BY 1 SEPARATOR '', ''
    ) AS `تسكن مع`,

    GROUP_CONCAT(DISTINCT family_livingwith.note ORDER BY family_livingwith.note SEPARATOR '', '') AS `ملاحظات السكن مع عائلة أخرى`,
    GROUP_CONCAT(DISTINCT family_visit.visit_name ORDER BY family_visit.visit_name SEPARATOR '', '') AS `الزيارة`,

    (CASE WHEN MAX(IFNULL(family_visitdetails.expenses_17_home, 0)) = 1 THEN ''نعم'' ELSE ''لا'' END) AS `هل يوجد طاقة شمسية؟`,
    GROUP_CONCAT(DISTINCT SolarAid.id ORDER BY SolarAid.id SEPARATOR '','') AS `SolarAid_id`,
    GROUP_CONCAT(DISTINCT SolarAid.name ORDER BY SolarAid.name SEPARATOR '', '') AS `جهة المساعدة - الطاقة الشمسية`,

    (CASE WHEN MAX(CASE WHEN IFNULL(family_visitdetails.aid_17_home, 0) > 0 THEN 1 ELSE 0 END) = 1 THEN ''نعم'' ELSE ''لا'' END) AS `هل يوجد مساعدة ترميم؟`,
    GROUP_CONCAT(DISTINCT RenovationAid.id ORDER BY RenovationAid.id SEPARATOR '','') AS `RenovationAid_id`,
    GROUP_CONCAT(DISTINCT RenovationAid.name ORDER BY RenovationAid.name SEPARATOR '', '') AS `الجهة الداعمة - ترميم`,

    (SELECT COUNT(person_family.id)
     FROM person_family
     WHERE person_family.family_id = family.id) AS `عدد أفراد الأسرة`,

    (SELECT COUNT(person.id)
     FROM person
     LEFT JOIN person_family ON person.id = person_family.person_id
     LEFT JOIN person_state ON person_state.person_id = person.id
     LEFT JOIN personstate ON person_state.personstate_id = personstate.id
     WHERE person_family.family_id = family.id
       AND person_state.current_state = ''1''
       AND LOWER(personstate.type) = LOWER(''Active'')
       AND person_state.family_id = family.id) AS `عدد المستفيدين`,

    (SELECT COUNT(person.id)
     FROM person
     LEFT JOIN person_family ON person.id = person_family.person_id
     LEFT JOIN person_state ON person_state.person_id = person.id
     LEFT JOIN personstate ON person_state.personstate_id = personstate.id
     LEFT JOIN sex ON sex.id = person.sex_id
     WHERE person_family.family_id = family.id
       AND person_state.current_state = ''1''
       AND LOWER(personstate.type) = LOWER(''Active'')
       AND sex.name = ''ذكر''
       AND person_state.family_id = family.id) AS `عدد الذكور المستفيدين`,

    (SELECT COUNT(person.id)
     FROM person
     LEFT JOIN person_family ON person.id = person_family.person_id
     LEFT JOIN person_state ON person_state.person_id = person.id
     LEFT JOIN personstate ON person_state.personstate_id = personstate.id
     LEFT JOIN sex ON sex.id = person.sex_id
     WHERE person_family.family_id = family.id
       AND person_state.current_state = ''1''
       AND LOWER(personstate.type) = LOWER(''Active'')
       AND sex.name = ''أنثى''
       AND person_state.family_id = family.id) AS `عدد الاناث المستفيدات`,
    ', @sql1, ',
    (SELECT COUNT(person.id)
     FROM person
     LEFT JOIN person_family ON person.id = person_family.person_id
     LEFT JOIN person_state ON person_state.person_id = person.id
     LEFT JOIN personstate ON person_state.personstate_id = personstate.id
     WHERE person_family.family_id = family.id
       AND person_state.current_state = ''1''
       AND LOWER(personstate.type) = LOWER(''Disactive'')
       AND person_state.family_id = family.id) AS `عدد غير المستفيدين`,

    (SELECT COUNT(person.id)
     FROM person
     LEFT JOIN person_family ON person.id = person_family.person_id
     LEFT JOIN person_state ON person_state.person_id = person.id
     LEFT JOIN personstate ON person_state.personstate_id = personstate.id
     LEFT JOIN sex ON sex.id = person.sex_id
     WHERE person_family.family_id = family.id
       AND person_state.current_state = ''1''
       AND LOWER(personstate.type) = LOWER(''Disactive'')
       AND sex.name = ''ذكر''
       AND person_state.family_id = family.id) AS `عدد الذكور غير المستفيدين`,

    (SELECT COUNT(person.id)
     FROM person
     LEFT JOIN person_family ON person.id = person_family.person_id
     LEFT JOIN person_state ON person_state.person_id = person.id
     LEFT JOIN personstate ON person_state.personstate_id = personstate.id
     LEFT JOIN sex ON sex.id = person.sex_id
     WHERE person_family.family_id = family.id
       AND person_state.current_state = ''1''
       AND LOWER(personstate.type) = LOWER(''Disactive'')
       AND sex.name = ''أنثى''
       AND person_state.family_id = family.id) AS `عدد الاناث غير المستفيدات`,
    ', @sql2);

IF (Distriburion_ID > 0) THEN
    SET @sql3 = CONCAT(@sql3,
    ',(SELECT CASE
          WHEN COUNT(signature_list.id) = 0 THEN NULL
          WHEN MIN(IFNULL(signature_list.RecievedMoney, 0)) = 1 AND MAX(IFNULL(signature_list.RecievedMoney, 0)) = 1 THEN ''نعم''
          WHEN MIN(IFNULL(signature_list.RecievedMoney, 0)) = 0 AND MAX(IFNULL(signature_list.RecievedMoney, 0)) = 0 THEN ''لا''
          ELSE ''جزئي''
      END
      FROM signature_list
      LEFT JOIN partner_distribution ON partner_distribution.id = signature_list.partner_distribution_id
      LEFT JOIN distribution ON distribution.id = partner_distribution.distribution_id
      WHERE signature_list.family_id = family.id
        AND distribution.id = ', Distriburion_ID, ') AS `استلمت المبلغ`');
END IF;

SET @sql3 = CONCAT(@sql3,
' FROM family
LEFT JOIN family_livingwith ON family.id IN (family_livingwith.family_id1, family_livingwith.family_id2)
LEFT JOIN family LivWithFamily1 ON LivWithFamily1.id = family_livingwith.family_id1
LEFT JOIN family LivWithFamily2 ON LivWithFamily2.id = family_livingwith.family_id2
LEFT JOIN family_visit ON family_visit.family_id = family.id
LEFT JOIN family_visitdetails ON family_visitdetails.family_visit_id = family_visit.id
LEFT JOIN aidsource SolarAid ON SolarAid.id = family_visitdetails.aidsource_16
LEFT JOIN aidsource RenovationAid ON RenovationAid.id = family_visitdetails.aidsource_17_home');

SET @where1 = ' WHERE 1 ';

IF (VisitName <> 'N/A' AND VisitName <> '' AND VisitName <> ' ') THEN
    SET @where1 = CONCAT(@where1, ' AND family_visit.visit_name = ''', VisitName, '''');
END IF;

IF (Donor_ID > 0) THEN
    IF (Distriburion_ID > 0) THEN
        SET @where1 = CONCAT(@where1,
            ' AND EXISTS (
                SELECT 1
                FROM signature_list sl_donor
                LEFT JOIN partner_distribution pdis_donor ON pdis_donor.id = sl_donor.partner_distribution_id
                LEFT JOIN partner_donor pd_donor ON pd_donor.id = pdis_donor.partner_donor_id
                WHERE sl_donor.family_id = family.id
                  AND pdis_donor.distribution_id = ', Distriburion_ID, '
                  AND pd_donor.donor_id = ', Donor_ID, ')');
    ELSE
        SET @where1 = CONCAT(@where1,
            ' AND EXISTS (
                SELECT 1
                FROM family_partner fp_donor
                LEFT JOIN partner_donor pd_donor ON pd_donor.id = fp_donor.partner_donor_id
                WHERE fp_donor.family_id = family.id
                  AND pd_donor.donor_id = ', Donor_ID, ')');
    END IF;
END IF;

IF (Partner_ID > 0) THEN
    IF (Distriburion_ID > 0) THEN
        SET @where1 = CONCAT(@where1,
            ' AND EXISTS (
                SELECT 1
                FROM signature_list sl_partner
                LEFT JOIN partner_distribution pdis_partner ON pdis_partner.id = sl_partner.partner_distribution_id
                LEFT JOIN partner_donor pd_partner ON pd_partner.id = pdis_partner.partner_donor_id
                WHERE sl_partner.family_id = family.id
                  AND pdis_partner.distribution_id = ', Distriburion_ID, '
                  AND pd_partner.partner_id = ', Partner_ID, ')');
    ELSE
        SET @where1 = CONCAT(@where1,
            ' AND EXISTS (
                SELECT 1
                FROM family_partner fp_partner
                LEFT JOIN partner_donor pd_partner ON pd_partner.id = fp_partner.partner_donor_id
                WHERE fp_partner.family_id = family.id
                  AND pd_partner.partner_id = ', Partner_ID, ')');
    END IF;
END IF;

IF (IsSolar >= 0) THEN
    SET @where1 = CONCAT(@where1, ' AND family_visitdetails.expenses_17_home = ', IsSolar);
END IF;

IF (SolarDonor_ID > 0) THEN
    SET @where1 = CONCAT(@where1, ' AND SolarAid.id = ', SolarDonor_ID);
END IF;

IF (IsRenovation >= 0) THEN
    SET @where1 = CONCAT(@where1, ' AND family_visitdetails.aid_17_home = ', IsRenovation);
END IF;

IF (RenovationDonor_ID > 0) THEN
    SET @where1 = CONCAT(@where1, ' AND RenovationAid.id = ', RenovationDonor_ID);
END IF;

IF (Distriburion_ID > 0) THEN
    SET @where1 = CONCAT(@where1,
        ' AND family.id IN (
            SELECT DISTINCT signature_list.family_id
            FROM signature_list
            LEFT JOIN partner_distribution ON partner_distribution.id = signature_list.partner_distribution_id
            LEFT JOIN distribution ON distribution.id = partner_distribution.distribution_id
            WHERE distribution.id = ', Distriburion_ID, ')');
END IF;

SET @group1 = ' GROUP BY family.id ';
SET @order1 = ' ORDER BY family.code ';

SET @sql4 = CONCAT(@sql3, @where1, @group1, @order1);

PREPARE stmt FROM @sql4;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql1 = NULL;
SET @sql2 = NULL;
SET @sql3 = NULL;
SET @sql4 = NULL;
SET @where1 = NULL;
SET @group1 = NULL;
SET @order1 = NULL;
SET @partner_scope = NULL;

END ;;

CREATE  PROCEDURE `Partner_Distribution`(IN `Partner_ID` INT, IN `Donor_ID` INT, IN `Distribution_ID` INT, IN `Year` VARCHAR(255))
BEGIN

DROP TABLE IF EXISTS t5;
DROP TABLE IF EXISTS t3;
SET @sql = NULL;
SET @sql1 = NULL;
SET @sql2 = NULL;
SET @sql3 = NULL;
SET @sql4 = NULL;


CREATE TABLE IF NOT EXISTS t3
SELECT t2.id, SUM(t2.PerMembersAmount) AS 'TotalDistributed', SUM(t2.TotalAmount) AS 'TotalAmount' FROM 
(
SELECT partner_distribution.id,
                CASE WHEN segmentsgroup_details.NumberOfMembers < t4.Max_Members THEN
                (SELECT COUNT(signature_list.family_id) * segmentsgroup_details.amount 
                    FROM signature_list 
                    LEFT JOIN partner_distribution ON signature_list.partner_distribution_id = partner_distribution.id
                    LEFT JOIN partner_donor on partner_donor.id = partner_distribution.partner_donor_id
                    WHERE signature_list.NumberOfBeneficiaries = segmentsgroup_details.NumberOfMembers 
                    AND partner_donor.partner_id = partner.id
                    AND partner_donor.donor_id = donor.id
                    AND partner_distribution.distribution_id = distribution.id
                 )
                
                WHEN segmentsgroup_details.NumberOfMembers >= t4.Max_Members THEN
                (SELECT COUNT(signature_list.family_id) * segmentsgroup_details.amount 
                    FROM signature_list 
                    LEFT JOIN partner_distribution ON signature_list.partner_distribution_id = partner_distribution.id
                    LEFT JOIN partner_donor on partner_donor.id = partner_distribution.partner_donor_id
                    WHERE signature_list.NumberOfBeneficiaries >= segmentsgroup_details.NumberOfMembers 
                    AND partner_donor.partner_id = partner.id
                    AND partner_donor.donor_id = donor.id
                    AND partner_distribution.distribution_id = distribution.id
                )
                END AS TotalAmount,
                
                CASE WHEN segmentsgroup_details.NumberOfMembers < t4.Max_Members THEN 
                (SELECT COUNT(signature_list.family_id) * segmentsgroup_details.amount 
                    FROM signature_list 
                    LEFT JOIN partner_distribution ON signature_list.partner_distribution_id = partner_distribution.id
                    LEFT JOIN partner_donor on partner_donor.id = partner_distribution.partner_donor_id
                    WHERE signature_list.NumberOfBeneficiaries = segmentsgroup_details.NumberOfMembers 
                    AND partner_donor.partner_id = partner.id 
                    AND signature_list.RecievedMoney = '1' 
                    AND partner_distribution.distribution_id = distribution.id
                )
                
                WHEN segmentsgroup_details.NumberOfMembers >= t4.Max_Members THEN
                (SELECT COUNT(signature_list.family_id) * segmentsgroup_details.amount 
                    FROM signature_list 
                    LEFT JOIN partner_distribution ON signature_list.partner_distribution_id = partner_distribution.id
                    LEFT JOIN partner_donor on partner_donor.id = partner_distribution.partner_donor_id
                    WHERE signature_list.NumberOfBeneficiaries >= segmentsgroup_details.NumberOfMembers 
                    AND partner_donor.partner_id = partner.id 
                    AND signature_list.RecievedMoney = '1' 
                    AND partner_distribution.distribution_id = distribution.id
                )
                END AS PerMembersAmount
                
                FROM partner 
				LEFT JOIN partner_donor on partner_donor.partner_id = partner.id
				LEFT JOIN donor on donor.id = partner_donor.donor_id
				LEFT JOIN partner_distribution on partner_distribution.partner_donor_id = partner_donor.id
                LEFT JOIN distribution on partner_distribution.distribution_id = distribution.id
                LEFT JOIN segmentsgroup on distribution.segmentsgroup_id = segmentsgroup.id
                LEFT JOIN segmentsgroup_details ON segmentsgroup_details.segmentsgroup_id = segmentsgroup.id
                LEFT JOIN signature_list ON signature_list.partner_distribution_id = partner_distribution.id
                LEFT JOIN (SELECT distribution.id, MAX(segmentsgroup_details.NumberOfMembers) as 'Max_Members' FROM segmentsgroup_details
                           LEFT JOIN segmentsgroup ON segmentsgroup_details.segmentsgroup_id = segmentsgroup.id
                           LEFT JOIN distribution ON distribution.segmentsgroup_id = segmentsgroup.id GROUP BY distribution.id) as t4 on t4.id =  distribution.id WHERE distribution.id = distribution.id 
                GROUP BY partner.id, distribution.id, segmentsgroup_details.id ORDER BY distribution.date) as t2 GROUP BY t2.id;
                 

CREATE TABLE IF NOT EXISTS t5 (id INT AUTO_INCREMENT PRIMARY KEY)

SELECT partner_distribution.id as 'partner_distribution_id', distribution.id as 'distribution_id', partner.id as 'partner_id', partner.name as 'الشريك', partner_distribution.listapproved as 'listapproved', t1.max_date, partner_distribution.recievedmoneyapproved,         
(select donor.id FROM donor where donor.id = partner_donor.donor_id) as 'donor_id',
 partner_distribution.partner_donor_id as 'partner_donor_id',
distribution.name as 'اسم التوزيعة',

(select donor.name FROM donor where donor.id = partner_donor.donor_id) as 'اسم الممول',

MONTHNAME(distribution.date) AS 'Month', YEAR(distribution.date) AS 'Year',

(SELECT GROUP_CONCAT(Concat('( ', partner_distribution_date.date, ': ', partner_distribution_date.time, ' )'))

FROM partner_distribution_date 

WHERE partner_distribution.id = partner_distribution_date.partner_distribution_id GROUP BY partner_distribution_date.partner_distribution_id) as 'تاريخ التوزيعة',

(SELECT COUNT(id) FROM signature_list WHERE partner_distribution_id = partner_distribution.id) AS 'العائلات',

(SELECT COUNT(signature_list.id) FROM signature_list WHERE partner_distribution.recievedmoneyapproved = 1 AND partner_distribution_id = partner_distribution.id and RecievedMoney = '1') AS 'العائلات المستلمة',

(SELECT COUNT(signature_list.id) FROM signature_list WHERE partner_distribution.recievedmoneyapproved = 1 AND partner_distribution_id = partner_distribution.id and RecievedMoney = '0') AS 'العائلات غير المستلمة',

CASE WHEN partner_distribution.listapproved <> 1 THEN 0 ELSE
 SUM(t3.TotalAmount) END as 'المبلغ الواجب توزيعه للعائلات',
 
partner_distribution.admincost as 'المبالغ الإدارية',

0 as 'ToBeDelevered', 

partner_distribution.delivered as 'المبلغ المسلم للكنيسة',


CASE WHEN 
partner_distribution.recievedmoneyapproved <> 1           
THEN 0 ELSE
SUM(t3.TotalDistributed) END as 'المبلغ الموزع للعائلات', 

partner_distribution.delivered - (partner_distribution.admincost + CASE WHEN partner_distribution.recievedmoneyapproved <> 1 THEN 0 ELSE
SUM(t3.TotalDistributed) END) as 'المبلغ المتبقي من كل توزيعة',

0 as 'المبلغ المتبقي'


FROM partner_distribution

LEFT JOIN distribution on partner_distribution.distribution_id = distribution.id
LEFT JOIN partner_donor on partner_donor.id = partner_distribution.partner_donor_id
LEFT JOIN partner on partner.id = partner_donor.partner_id 
LEFT JOIN donor on donor.id = partner_donor.donor_id 

LEFT JOIN (SELECT partner_distribution.id as partner_distribution_id, MAX(partner_distribution_date.date) as max_date
           FROM partner_distribution LEFT JOIN partner_distribution_date ON partner_distribution.id = partner_distribution_date.partner_distribution_id
           GROUP BY  partner_distribution.id)
           as t1 ON partner_distribution.id = t1.partner_distribution_id

LEFT JOIN t3 ON t3.id = partner_distribution.id GROUP BY partner_distribution.id
ORDER BY partner.id, distribution.Date;

SET @sql = 'UPDATE t5 SET t5.`المبلغ المتبقي` = t5.`المبلغ المتبقي من كل توزيعة` + CASE WHEN (SELECT SUM(s.`المبلغ المتبقي من كل توزيعة`) FROM (SELECT * FROM t5) AS s WHERE t5.partner_id = s.partner_id AND s.id < t5.id) is null THEN 0 ELSE (SELECT SUM(s.`المبلغ المتبقي من كل توزيعة`) FROM (SELECT * FROM t5) AS s WHERE t5.partner_id = s.partner_id AND s.id < t5.id) END WHERE t5.`المبلغ المسلم للكنيسة` <> 0 and t5.`recievedmoneyapproved` <> 0 AND t5.`العائلات المستلمة` <> 0';

PREPARE stmt FROM @sql;
EXECUTE stmt;

SET @sql = null;

SET @sql = 'UPDATE t5 SET t5.`ToBeDelevered` = t5.`المبلغ الواجب توزيعه للعائلات` + t5.`المبالغ الإدارية` WHERE t5.listapproved = 1;';

PREPARE stmt FROM @sql;
EXECUTE stmt;

SET @sql = null;


SET @sql = 'UPDATE t5 t INNER JOIN t5 s ON t.id = s.id +1 SET t.`ToBeDelevered` = t.`ToBeDelevered` - CASE WHEN s.`المبلغ المتبقي` IS null THEN 0 ELSE s.`المبلغ المتبقي` END WHERE t.partner_id = s.partner_id and t.listapproved = 1 and t.`المبلغ المسلم للكنيسة` <> 0;';

PREPARE stmt FROM @sql;
EXECUTE stmt;

SET @sql = null;

IF (Partner_ID = -1 AND Distribution_ID = -1 AND Donor_ID = 0) THEN BEGIN
    SET @sql1 = "SELECT t5.distribution_id as 'Distribution ID', t5.`اسم التوزيعة` AS 'التوزيعة',t5.`partner_donor_id`,t5.`اسم الممول` AS 'الممول', CONCAT(t5.`Month`, '/', t5.`Year`) as 'شهر التوزيعة', COUNT(t5.partner_id) AS 'عدد الكنائس المشاركة', SUM(t5.`العائلات`) AS 'مجموع العائلات', SUM(t5.`العائلات المستلمة`) AS 'العائلات المستلمة', SUM(t5.`العائلات غير المستلمة`) AS 'العائلات غير المستلمة', SUM(t5.`المبالغ الإدارية`) AS 'المبالغ الإدارية', SUM(t5.`المبلغ الواجب توزيعه للعائلات`) AS 'المبلغ الواجب توزيعه للعائلات', SUM(t5.`ToBeDelevered`) as 'المبلغ الواجب تسليمه للكنيسة',SUM(t5.`المبلغ المسلم للكنيسة`) AS 'مجموع المبالغ المسلمة للكنيسة', SUM(t5.`المبلغ الموزع للعائلات`) AS 'مجموع المبلغ الموزع للعائلات' , SUM(t5.`المبلغ المتبقي`) AS 'المبلغ المتبقي' FROM t5 GROUP BY t5.distribution_id";
    PREPARE stmt FROM @sql1;
    EXECUTE stmt;
    END;
ELSE BEGIN

    SET @sql1 = CONCAT('select t5.`partner_distribution_id`, t5.`listapproved`, t5.`distribution_id`, t5.`partner_id`,t5.`donor_id`,t5.`partner_donor_id`, t5.`الشريك`, t5.`اسم التوزيعة`, t5.`اسم الممول` , CONCAT(t5.`Month`, ''/'', t5.`Year`) as ''شهر التوزيعة'', t5.`تاريخ التوزيعة`, t5.`المبالغ الإدارية`, t5.`العائلات`, t5.`العائلات المستلمة`,  t5.`العائلات غير المستلمة`, t5.`المبلغ الواجب توزيعه للعائلات`,t5.`ToBeDelevered` as ''المبلغ الواجب تسليمه للكنيسة'', t5.`المبلغ المسلم للكنيسة`,CASE WHEN (t5.listapproved = 0 or t5.`المبلغ المسلم للكنيسة` = 0) then 0 else t5.`المبلغ المسلم للكنيسة` - t5.`ToBeDelevered` END AS ''الفرق'', t5.`المبلغ الموزع للعائلات`, t5.`المبلغ المتبقي` FROM t5 WHERE t5.Year =', Year);

    if (Partner_ID <> -1 AND Partner_ID IS NOT null) THEN
    SET @sql1 = CONCAT(@sql1, ' AND t5.`partner_id` = ', Partner_ID);
    END IF;

    if (Distribution_ID <> -1 AND Distribution_ID IS NOT null) THEN
    SET @sql1 = CONCAT(@sql1, ' AND t5.`distribution_id` = ', Distribution_ID);
    END IF;

if (Donor_ID <> 0 AND Donor_ID IS NOT null) THEN
    SET @sql1 = CONCAT(@sql1, ' AND t5.`donor_id` = ', Donor_ID);
    END IF;

    SET @sql2 = CONCAT(@sql1, ' AND (t5.max_date >= DATE(NOW()) OR t5.max_date is null) ORDER BY t5.id;');

    SET @sql3 = CONCAT(@sql1, ' AND t5.max_date < DATE(NOW()) and (t5.recievedmoneyapproved = ''0'' or t5.`المبالغ الإدارية`  = ''0'' or t5.`المبلغ المسلم للكنيسة` = 0 or t5.`العائلات المستلمة` = 0) ORDER BY t5.id;');

    SET @sql4 = CONCAT(@sql1, ' AND t5.max_date < DATE(NOW()) and t5.recievedmoneyapproved = ''1'' and t5.`المبالغ الإدارية` <> ''0'' and t5.`المبلغ المسلم للكنيسة` <> 0 and t5.`العائلات المستلمة` <> 0 ORDER BY t5.id;');


    PREPARE stmt FROM @sql2;
    EXECUTE stmt;

    PREPARE stmt FROM @sql3;
    EXECUTE stmt;

    PREPARE stmt FROM @sql4;
    EXECUTE stmt;
END;
END IF;

SET @sql = NULL;
SET @sql1 = NULL;
SET @sql2 = NULL;
SET @sql3 = NULL;
SET @sql4 = NULL;
 
 

END ;;

CREATE  PROCEDURE `Partner_Report`(IN `Partner_ID` INT, IN `Parish_ID` INT)
BEGIN

set @sql1 = 'SELECT person.id, family.code as ''رمز العائلة'' \r\n, case family_partner.IsActive when 1 then ''فعالة'' else ''غير فعالة'' end as ''حالة العائلة'' \r\n, (CONCAT( person.first_Name,'' '',person.father_name,'' '', person.last_name)) as ''الاسم الثلاثي''  \r\n, parish.Name as ''الطائفة'' \r\n, year(person.DOB) as ''المواليد''\r\n, person.national_Number as ''الرقم الوطني''\r\n, (SELECT maritalstatus.name from maritalstatus WHERE maritalstatus.id = person.maritalstatus_id) as ''الحالة الاجتماعية''\r\n, family.landline as ''الرقم الأرضي''\r\n, family.mobile as ''رقم الموبايل''\r\n, (SELECT personstate.name from personstate where personstate.id = person_state.personstate_id) as ''حالة الفرد''\r\n, (SELECT GROUP_CONCAT(if(relation.name = ''N/A'',''مستلم'', relation.name)) from relation where relation.id = person_family.relation_id) as ''الصفة الأسرية''\r\n, (SELECT GROUP_CONCAT(education.name)from education where education.id = person_education.education_id) as ''الدراسة''\r\n, person_education.Note as ''وصف الدراسة''\r\n,  (SELECT GROUP_CONCAT(disease.name) from disease where disease.id = person_disease.disease_id) as ''المرض''\r\n, (SELECT GROUP_CONCAT(workexp.name)from workexp where workexp.id = person_workexp.workExp_id) as ''العمل''\r\n,  street.name as ''موقع المنزل''\r\n,  family.address as ''عنوان المنزل التفصيلي'' \r\n,hometype.name as ''نوع السكن'' \r\n,isdisplaced.name as ''حالة النزوح''   \r\n\r\nfrom person \r\nLEFT join person_family on person_family.person_id =person.id  \r\nLEFT JOIN family on family.id = person_family.family_id  LEFT JOIN family_partner on family_partner.family_id = family.id \r\nLEFT join person_education on person_education.person_id = person.id  \r\nLEFT join parish on family.parish_id = parish.id \r\nLEFT join person_workexp on person_workexp.person_id = person.id \r\nLEFT join person_disease on person_disease.person_id = person.id \r\nLEFT JOIN person_state on person_state.person_id = person.id  \r\nLEFT JOIN street on street.id = family.street_id \r\nLEFT JOIN hometype on hometype.id = family.hometype_id  \r\nLEFT JOIN isdisplaced on isdisplaced.id = family.isDisplaced_id ';

 SET @where1 = ' where person_state.current_state = 1 '; 
 IF (Partner_ID <> -1) THEN 
 	SET @where1 = concat(@where1,' and family_partner.partner_id = ',Partner_ID);
 End If;
  IF (Parish_ID <> -1) THEN 
 	SET @where1 = concat(@where1,' and family.parish_id = ',Parish_ID);
 End If;
 
 set @groupby1 = ' GROUP BY person.id ';
 set @orderby1 = ' ORDER BY `رمز العائلة` ASC ,`الصفة الأسرية` DESC; ';
  
 set @query = concat(@sql1,@where1,@groupby1,@orderby1);

PREPARE stmt FROM @query;
EXECUTE stmt;   

END ;;

CREATE  PROCEDURE `sp_sync_familymembersnumber`(
    IN p_family_id INT
)
    MODIFIES SQL DATA
proc: BEGIN

    DECLARE v_beneficiaries INT DEFAULT 0;
    DECLARE v_all_members INT DEFAULT 0;

    DECLARE v_latest_id INT DEFAULT NULL;
    DECLARE v_old_beneficiaries INT DEFAULT NULL;
    DECLARE v_old_all_members INT DEFAULT NULL;
    DECLARE v_latest_date DATE DEFAULT NULL;


    IF p_family_id IS NULL THEN
        LEAVE proc;
    END IF;


    IF NOT EXISTS (
        SELECT 1
        FROM `family`
        WHERE `id` = p_family_id
        LIMIT 1
    ) THEN
        LEAVE proc;
    END IF;


    
    SELECT COUNT(DISTINCT `person_id`)
    INTO v_beneficiaries
    FROM `person_state`
    WHERE `family_id` = p_family_id
      AND `current_state` = 1
      AND `personstate_id` IN (0, 1, 6, 8);


    
    SELECT COUNT(DISTINCT `person_id`)
    INTO v_all_members
    FROM `person_state`
    WHERE `family_id` = p_family_id;


    
    SELECT

        (
            SELECT `id`
            FROM `familymembersnumber`
            WHERE `family_id` = p_family_id
            ORDER BY `date` DESC, `id` DESC
            LIMIT 1
        ),

        (
            SELECT `NumberOfBeneficiaries`
            FROM `familymembersnumber`
            WHERE `family_id` = p_family_id
            ORDER BY `date` DESC, `id` DESC
            LIMIT 1
        ),

        (
            SELECT `NumberOfAllMembers`
            FROM `familymembersnumber`
            WHERE `family_id` = p_family_id
            ORDER BY `date` DESC, `id` DESC
            LIMIT 1
        ),

        (
            SELECT DATE(`date`)
            FROM `familymembersnumber`
            WHERE `family_id` = p_family_id
            ORDER BY `date` DESC, `id` DESC
            LIMIT 1
        )

    INTO
        v_latest_id,
        v_old_beneficiaries,
        v_old_all_members,
        v_latest_date;


    
    IF v_latest_id IS NULL THEN

        INSERT INTO `familymembersnumber`
        (
            `family_id`,
            `NumberOfBeneficiaries`,
            `NumberOfAllMembers`,
            `Note`,
            `date`
        )
        VALUES
        (
            p_family_id,
            v_beneficiaries,
            v_all_members,
            'Automatic family members sync',
            CURDATE()
        );


    
    ELSEIF
        NOT (v_old_beneficiaries <=> v_beneficiaries)
        OR NOT (v_old_all_members <=> v_all_members)
    THEN

        
        IF v_latest_date = CURDATE() THEN

            UPDATE `familymembersnumber`
            SET
                `NumberOfBeneficiaries` = v_beneficiaries,
                `NumberOfAllMembers` = v_all_members,
                `Note` = 'Automatic family members sync'
            WHERE `id` = v_latest_id;

        
        ELSE

            INSERT INTO `familymembersnumber`
            (
                `family_id`,
                `NumberOfBeneficiaries`,
                `NumberOfAllMembers`,
                `Note`,
                `date`
            )
            VALUES
            (
                p_family_id,
                v_beneficiaries,
                v_all_members,
                'Automatic family members sync',
                CURDATE()
            );

        END IF;

    END IF;

END ;;

CREATE  PROCEDURE `Update_Living_With`(IN `Family_ID` INT)
BEGIN
DROP TABLE IF EXISTS t3; 
SET @where1 = ' where 1'; 
 IF (Family_ID <> '') THEN 
 	SET @where1 = concat(@where1
				,' and family_id1 = ',Family_ID 
                ,' or  family_id2 = ',Family_ID );
 End If;
   
SET @create_sql1 = CONCAT('
	CREATE TABLE IF NOT EXISTS t3 
	SELECT id
	, IF(`family_id1` =', Family_ID,', `family_id2`, `family_id1`) as family_id 
	, note 
	, IFNULL((SELECT CONCAT(person.first_Name, '' '', person.father_name, '' '', person.last_name)
           FROM person 
           LEFT JOIN person_family ON person_family.person_id = person.id
           WHERE person_family.isReceiver = ''1'' 
           AND (person_family.family_id = IF(`family_id1` =', Family_ID,', `family_id2`, `family_id1`))),''ليس هناك مستلم حالياً'') as ''المستلم'' 
	from family_livingwith' , @where1);
PREPARE stmt FROM @create_sql1;
EXECUTE stmt;
  
SELECT * from t3;
  
DROP TABLE IF EXISTS t3;
END ;;

CREATE  PROCEDURE `work_schedule`(IN `year` VARCHAR(255), IN `Donor_ID` INT)
BEGIN

SET @sql = NULL;
SELECT GROUP_CONCAT(DISTINCT CONCAT(' MAX(CASE WHEN t1.distribution = ''',distribution.name,''' THEN t1.date END) as ''', distribution.name,'''')) 
 INTO @sql FROM distribution WHERE year(distribution.date) = year;
SET @s1 = ' and 1 '; 
IF(Donor_ID != 0) THEN
SET @s1 = concat(' and partner_donor.donor_id = ' ,Donor_ID);
END IF;

IF (@sql IS NOT null) THEN  BEGIN
SET @sql = CONCAT('SELECT  t1.partner as ''Partner'', t1.donor as ''Donor'',', @sql, 
' FROM 
(SELECT partner.id as partner_id,
distribution.id as distribution_id,
distribution.Name as distribution,
partner.name as partner,
 donor.name as donor,
(CASE WHEN MIN(partner_distribution_date.date) IS NULL THEN ''لم يتم تحديد تاريخ بعد'' ELSE CONCAT(MIN(partner_distribution_date.date),'' '', partner_distribution_date.time) END) as date 
 FROM partner 
 LEFT JOIN partner_donor on partner_donor.partner_id = partner.id
 LEFT JOIN donor on donor.id = partner_donor.donor_id
 LEFT JOIN partner_distribution ON partner_distribution.partner_donor_id = partner_donor.id  
 LEFT JOIN distribution ON partner_distribution.distribution_id = distribution.id 
 LEFT JOIN partner_distribution_date on partner_distribution.id = partner_distribution_date.partner_distribution_id 
 WHERE year(distribution.date) = ''',year,'''', @s1,' GROUP BY partner.id, distribution.id ) as t1 
GROUP BY t1.partner_id ORDER BY t1.partner_id');

PREPARE stmt FROM @sql;
EXECUTE stmt;
END;
END IF;
END ;;

