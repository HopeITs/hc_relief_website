CREATE TABLE `agerange` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_bin NOT NULL,
  `min_age` varchar(50) COLLATE utf8mb4_bin NOT NULL,
  `max_age` varchar(50) COLLATE utf8mb4_bin NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `aid` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(50) COLLATE utf8mb4_bin NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `aid_marks` (
  `id` int NOT NULL AUTO_INCREMENT,
  `numbers` int DEFAULT NULL,
  `mark` float NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `aidperiod` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `aidsource` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(50) COLLATE utf8mb4_bin NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `asset` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(50) COLLATE utf8mb4_bin NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `assetloos_marks` (
  `id` int NOT NULL AUTO_INCREMENT,
  `type` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `numbers` int DEFAULT NULL,
  `mark` float NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `babies_marks` (
  `id` int NOT NULL AUTO_INCREMENT,
  `numbers` int DEFAULT NULL,
  `mark` float NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `backgrounds` (
  `id` int NOT NULL,
  `name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `Image` longblob,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `beds` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(100) COLLATE utf8mb4_bin NOT NULL,
  `mark` float NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `NAME` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `buildingcondition` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(100) COLLATE utf8mb4_bin NOT NULL,
  `mark` float NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `NAME` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `buildingconditionstate` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_bin NOT NULL,
  `name_en` varchar(50) COLLATE utf8mb4_bin NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `cartype` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(10) COLLATE utf8mb4_bin NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `children_marks` (
  `id` int NOT NULL AUTO_INCREMENT,
  `numbers` int DEFAULT NULL,
  `mark` float NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `disability_marks` (
  `id` int NOT NULL AUTO_INCREMENT,
  `numbers` int DEFAULT NULL,
  `mark` float NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `disease` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(100) COLLATE utf8mb4_bin NOT NULL,
  `diseasecategory_id` int DEFAULT NULL,
  `isfatal` int NOT NULL DEFAULT '0',
  `isdisability` int NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  KEY `diseasecategory_id` (`diseasecategory_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `disease_marks` (
  `id` int NOT NULL AUTO_INCREMENT,
  `numbers` int DEFAULT NULL,
  `mark` float NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `diseasecategory` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(50) COLLATE utf8mb4_bin NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `distribution` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `rate` float DEFAULT NULL,
  `segmentsgroup_id` int NOT NULL,
  `date` date DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`),
  KEY `segmentsgroup_id` (`segmentsgroup_id`),
  CONSTRAINT `FK_distribution1` FOREIGN KEY (`segmentsgroup_id`) REFERENCES `segmentsgroup` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `donor` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `education` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(50) COLLATE utf8mb4_bin NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `educationfield` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(200) COLLATE utf8mb4_bin DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `educationtype` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(50) COLLATE utf8mb4_bin NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `elderlies_marks` (
  `id` int NOT NULL AUTO_INCREMENT,
  `numbers` int DEFAULT NULL,
  `mark` float NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `electricaldavices` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  `mark` float NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `expenses` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `expenses_marks` (
  `id` int NOT NULL AUTO_INCREMENT,
  `MIN` float DEFAULT NULL,
  `MAX` float DEFAULT NULL,
  `expenses_mark` float NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `expensestype` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `experience` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  `multiplication_factor` float NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `f3` (
  `family_id` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `family_id_1` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `family` (
  `id` int NOT NULL AUTO_INCREMENT,
  `old_id` int DEFAULT NULL,
  `code` varchar(5) COLLATE utf8mb4_bin DEFAULT NULL,
  `parish_id` int DEFAULT NULL,
  `family_number` varchar(51) COLLATE utf8mb4_bin DEFAULT NULL,
  `landline` varchar(20) COLLATE utf8mb4_bin DEFAULT NULL,
  `mobile` varchar(21) COLLATE utf8mb4_bin DEFAULT NULL,
  `street_id` int DEFAULT NULL,
  `location_latitude` decimal(8,6) DEFAULT NULL,
  `location_longitude` decimal(8,6) DEFAULT NULL,
  `address` varchar(122) COLLATE utf8mb4_bin DEFAULT NULL,
  `building_number` int DEFAULT NULL,
  `floor` int DEFAULT NULL,
  `LivingWithFamily` int DEFAULT NULL,
  `InEvaluation` int DEFAULT NULL,
  `InEvaluationBy` varchar(20) COLLATE utf8mb4_bin NOT NULL,
  `evaluationdate` date DEFAULT NULL,
  `evaluationnote` varchar(200) COLLATE utf8mb4_bin DEFAULT NULL,
  `Approved` int DEFAULT NULL,
  `approvedby` varchar(10) COLLATE utf8mb4_bin DEFAULT NULL,
  `approvaldate` date DEFAULT NULL,
  `PDM` int DEFAULT NULL,
  `pdmby` varchar(10) COLLATE utf8mb4_bin DEFAULT NULL,
  `pdmdate` date DEFAULT NULL,
  `PVM` int DEFAULT NULL,
  `pvmby` varchar(10) COLLATE utf8mb4_bin DEFAULT NULL,
  `pvmdate` date DEFAULT NULL,
  `Complaint` int NOT NULL,
  `complaintby` varchar(10) COLLATE utf8mb4_bin NOT NULL,
  `complaintdate` date NOT NULL,
  `partnernote` varchar(200) COLLATE utf8mb4_bin DEFAULT NULL,
  `complaintnote` varchar(200) COLLATE utf8mb4_bin NOT NULL,
  `Note` varchar(200) COLLATE utf8mb4_bin DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `FK_family1` (`parish_id`),
  KEY `FK_family2` (`street_id`),
  CONSTRAINT `FK_family1` FOREIGN KEY (`parish_id`) REFERENCES `parish` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family2` FOREIGN KEY (`street_id`) REFERENCES `street` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `family_assets` (
  `id` int NOT NULL AUTO_INCREMENT,
  `family_id` int DEFAULT NULL,
  `visit_id` int NOT NULL,
  `asset_id` int DEFAULT NULL,
  `hometype_id_asset` int DEFAULT NULL,
  `expenses_amount_6_asset` int DEFAULT NULL,
  `expenses_amount_12_asset` int DEFAULT NULL,
  `income_4` int DEFAULT NULL,
  `asset_heirs_number` int DEFAULT NULL,
  `asset_address` varchar(89) COLLATE utf8mb4_bin DEFAULT NULL,
  `isLoss` int DEFAULT NULL,
  `isLoss_note` varchar(95) COLLATE utf8mb4_bin DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `FK_family_assets1` (`family_id`),
  KEY `FK_family_assets2` (`asset_id`),
  KEY `FK_family_assets3` (`hometype_id_asset`),
  KEY `FK_family_assets4` (`visit_id`),
  CONSTRAINT `FK_family_assets1` FOREIGN KEY (`family_id`) REFERENCES `family` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `FK_family_assets2` FOREIGN KEY (`asset_id`) REFERENCES `asset` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_assets3` FOREIGN KEY (`hometype_id_asset`) REFERENCES `hometype` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_assets4` FOREIGN KEY (`visit_id`) REFERENCES `family_visit` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `family_cars` (
  `id` int NOT NULL AUTO_INCREMENT,
  `family_id` int DEFAULT NULL,
  `visit_id` int NOT NULL,
  `asset_hometype_id` int DEFAULT NULL,
  `asset_note` varchar(28) COLLATE utf8mb4_bin DEFAULT NULL,
  `asset_release` int DEFAULT NULL,
  `asset_type` int DEFAULT NULL,
  `expensestype_18` int DEFAULT NULL,
  `expenses_amount_18` int DEFAULT NULL,
  `loss_4` int DEFAULT NULL,
  `loss_note_4` varchar(47) COLLATE utf8mb4_bin DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `FK_family_cars1` (`family_id`),
  KEY `FK_family_cars2` (`asset_hometype_id`),
  KEY `FK_family_cars3` (`asset_type`),
  KEY `FK_family_cars4` (`expensestype_18`),
  KEY `FK_family_cars5` (`visit_id`),
  CONSTRAINT `FK_family_cars1` FOREIGN KEY (`family_id`) REFERENCES `family` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `FK_family_cars2` FOREIGN KEY (`asset_hometype_id`) REFERENCES `hometype` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_cars3` FOREIGN KEY (`asset_type`) REFERENCES `cartype` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_cars4` FOREIGN KEY (`expensestype_18`) REFERENCES `expensestype` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_cars5` FOREIGN KEY (`visit_id`) REFERENCES `family_visit` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `family_income` (
  `id` int NOT NULL AUTO_INCREMENT,
  `family_id` int DEFAULT NULL,
  `visit_id` int NOT NULL,
  `income_id` int DEFAULT NULL,
  `income_amount` int DEFAULT NULL,
  `income_note` varchar(99) COLLATE utf8mb4_bin DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `FK_family_income1` (`family_id`),
  KEY `FK_family_income2` (`income_id`),
  KEY `FK_family_income3` (`visit_id`),
  CONSTRAINT `FK_family_income1` FOREIGN KEY (`family_id`) REFERENCES `family` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `FK_family_income2` FOREIGN KEY (`income_id`) REFERENCES `income` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_income3` FOREIGN KEY (`visit_id`) REFERENCES `family_visit` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `family_livingwith` (
  `id` int NOT NULL AUTO_INCREMENT,
  `family_id1` int DEFAULT NULL,
  `family_id2` int DEFAULT NULL,
  `note` varchar(200) COLLATE utf8mb4_bin DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `FK_familylivingwith1` (`family_id1`),
  KEY `FK_familylivingwith2` (`family_id2`),
  CONSTRAINT `FK_familylivingwith1` FOREIGN KEY (`family_id1`) REFERENCES `family` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `FK_familylivingwith2` FOREIGN KEY (`family_id2`) REFERENCES `family` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `family_partner` (
  `id` int NOT NULL AUTO_INCREMENT,
  `family_id` int DEFAULT NULL,
  `partner_donor_id` int NOT NULL,
  `IsActive` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_family_partner1` (`family_id`),
  KEY `fk_family_partner2` (`partner_donor_id`),
  KEY `idx_family_partner_family` (`family_id`),
  CONSTRAINT `fk_family_partner1` FOREIGN KEY (`family_id`) REFERENCES `family` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_family_partner2` FOREIGN KEY (`partner_donor_id`) REFERENCES `partner_donor` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `family_statistics` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(300) COLLATE utf8mb4_bin NOT NULL,
  `name_fr` varchar(500) COLLATE utf8mb4_bin NOT NULL,
  `statis_num` float DEFAULT NULL,
  `logo` varchar(500) COLLATE utf8mb4_bin NOT NULL,
  `family_statis_type_id` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `family_visit` (
  `id` int NOT NULL AUTO_INCREMENT,
  `family_id` int DEFAULT NULL,
  `visitor1_id` int NOT NULL,
  `visitor2_id` int NOT NULL,
  `othervisitors` varchar(100) COLLATE utf8mb4_bin NOT NULL,
  `visittype_id` int DEFAULT NULL,
  `visit_name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `visitstate_id` int DEFAULT NULL,
  `Scedualed_Visit_date` date DEFAULT NULL,
  `Scedualed_Visit_time` varchar(11) COLLATE utf8mb4_bin DEFAULT NULL,
  `Visit_date` date DEFAULT NULL,
  `canceled_reason` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  `story` longtext COLLATE utf8mb4_bin,
  `link1` mediumtext COLLATE utf8mb4_bin,
  `link2` mediumtext COLLATE utf8mb4_bin,
  `link3` mediumtext COLLATE utf8mb4_bin,
  PRIMARY KEY (`id`),
  KEY `family_id` (`family_id`),
  KEY `visittype_id` (`visittype_id`),
  KEY `visitstate_id` (`visitstate_id`),
  KEY `FK_family_visit2` (`visitor1_id`),
  KEY `FK_family_visit3` (`visitor2_id`),
  KEY `idx_family_visit_family` (`family_id`),
  KEY `idx_family_visit_visitname` (`visit_name`),
  CONSTRAINT `FK_family_visit1` FOREIGN KEY (`family_id`) REFERENCES `family` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visit2` FOREIGN KEY (`visitor1_id`) REFERENCES `visitor` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visit3` FOREIGN KEY (`visitor2_id`) REFERENCES `visitor` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visit4` FOREIGN KEY (`visittype_id`) REFERENCES `visittype` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visit5` FOREIGN KEY (`visitstate_id`) REFERENCES `visitstate` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `family_visitdetails` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `family_visit_id` int NOT NULL,
  `hometype_id` int DEFAULT NULL,
  `expenses_amount_6_12_home` int DEFAULT NULL,
  `expensestype_6_12_home` int DEFAULT NULL,
  `aidsource_5_3_home` int DEFAULT NULL,
  `aid_amount_5_3_home` int DEFAULT NULL,
  `aidperiod_5_3_home` int DEFAULT NULL,
  `parish_id_home` int DEFAULT NULL,
  `heirs_number` int DEFAULT NULL,
  `expenses_amount_6_home2` int DEFAULT NULL,
  `expensestype_6_home2` int DEFAULT NULL,
  `home_description` varchar(70) COLLATE utf8mb4_bin DEFAULT NULL,
  `isdisplaced_id` int DEFAULT NULL,
  `rooms_number` int DEFAULT NULL,
  `expenses_7_home` int DEFAULT NULL,
  `amper_number_7_home` decimal(10,1) DEFAULT NULL,
  `expenses_amount_7_home` int DEFAULT NULL,
  `aid_4` varchar(3) COLLATE utf8mb4_bin DEFAULT NULL,
  `aidsource_4` int DEFAULT NULL,
  `aid_amount_4` int DEFAULT NULL,
  `aidperiod_4` int DEFAULT NULL,
  `expenses_16_home` int DEFAULT NULL,
  `expenses_17_home` int DEFAULT NULL,
  `amper_number_17_home` decimal(10,1) DEFAULT NULL,
  `aid_16` varchar(3) COLLATE utf8mb4_bin DEFAULT NULL,
  `aidsource_16` int DEFAULT NULL,
  `aid_amount_16` int DEFAULT NULL,
  `aidperiod_16` int DEFAULT NULL,
  `isElectricity` int DEFAULT NULL,
  `electricity_note` varchar(121) COLLATE utf8mb4_bin DEFAULT NULL,
  `electricaldevices_1` int DEFAULT NULL,
  `electricaldevices_2` int DEFAULT NULL,
  `electricaldevices_3` int DEFAULT NULL,
  `heating_cooling_devices/1` int DEFAULT NULL,
  `heating_cooling_devices/2` int DEFAULT NULL,
  `heating_cooling_devices/3` int DEFAULT NULL,
  `heating_cooling_devices/4` int DEFAULT NULL,
  `aid_14` varchar(3) COLLATE utf8mb4_bin DEFAULT NULL,
  `aidsource_14` int DEFAULT NULL,
  `aid_amount_14` int DEFAULT NULL,
  `aidperiod_14` int DEFAULT NULL,
  `buildingcondition_1` int DEFAULT NULL,
  `buildingcondition_2` int DEFAULT NULL,
  `buildingcondition_3` int DEFAULT NULL,
  `buildingcondition_5` int DEFAULT NULL,
  `buildingcondition_8` int DEFAULT NULL,
  `beds_id` int DEFAULT NULL,
  `livingroom_id` int DEFAULT NULL,
  `asset_3` varchar(3) COLLATE utf8mb4_bin DEFAULT NULL,
  `isAsset` varchar(3) COLLATE utf8mb4_bin DEFAULT NULL,
  `expenses_1` int DEFAULT NULL,
  `expenses_amount_3` int DEFAULT NULL,
  `expenses_amount_19` int DEFAULT NULL,
  `expenses_amount_20` int DEFAULT NULL,
  `expenses_amount_2_home` int DEFAULT NULL,
  `expenses_amount_11` int DEFAULT NULL,
  `expenses_amount_21` int DEFAULT NULL,
  `expenses_amount_22` int DEFAULT NULL,
  `expenses_10` varchar(81) COLLATE utf8mb4_bin DEFAULT NULL,
  `expenses_amount_10` int DEFAULT NULL,
  `SellingFurniture` int DEFAULT NULL,
  `SellingFurniture_type_id/1` int DEFAULT NULL,
  `SellingFurniture_type_id/2` int DEFAULT NULL,
  `income_11` int DEFAULT NULL,
  `hasincome` varchar(3) COLLATE utf8mb4_bin DEFAULT NULL,
  `income_12` varchar(3) COLLATE utf8mb4_bin DEFAULT NULL,
  `income_relation_id_12` int DEFAULT NULL,
  `income_address_12` varchar(65) COLLATE utf8mb4_bin DEFAULT NULL,
  `aid_amount_30` int DEFAULT NULL,
  `aidperiod_30` int DEFAULT NULL,
  `aid_11` varchar(3) COLLATE utf8mb4_bin DEFAULT NULL,
  `aidsource_11` int DEFAULT NULL,
  `aid_amount_11` int DEFAULT NULL,
  `aidperiod_11` int DEFAULT NULL,
  `aid_note_11` varchar(114) COLLATE utf8mb4_bin DEFAULT NULL,
  `aid_12` varchar(3) COLLATE utf8mb4_bin DEFAULT NULL,
  `aidsource_12` int DEFAULT NULL,
  `aid_amount_12` int DEFAULT NULL,
  `aidperiod_12` int DEFAULT NULL,
  `aid_note_12` varchar(41) COLLATE utf8mb4_bin DEFAULT NULL,
  `aid_20` varchar(3) COLLATE utf8mb4_bin DEFAULT NULL,
  `aidsource_20` int DEFAULT NULL,
  `aid_amount_20` int DEFAULT NULL,
  `aidperiod_20` int DEFAULT NULL,
  `aid_note_20` varchar(90) COLLATE utf8mb4_bin DEFAULT NULL,
  `aid_19` varchar(3) COLLATE utf8mb4_bin DEFAULT NULL,
  `aidsource_19` int DEFAULT NULL,
  `aid_amount_19` int DEFAULT NULL,
  `aidperiod_19` int DEFAULT NULL,
  `aid_note_19` varchar(77) COLLATE utf8mb4_bin DEFAULT NULL,
  `aid_17_home` varchar(3) COLLATE utf8mb4_bin DEFAULT NULL,
  `aidsource_17_home` int DEFAULT NULL,
  `aid_amount_17_home` int DEFAULT NULL,
  `aidperiod_17_home` int DEFAULT NULL,
  `aid_note_17_home` varchar(162) COLLATE utf8mb4_bin DEFAULT NULL,
  `aid_16_home` varchar(3) COLLATE utf8mb4_bin DEFAULT NULL,
  `aidsource_16_home` int DEFAULT NULL,
  `aid_amount_16_home` int DEFAULT NULL,
  `aidperiod_16_home` int DEFAULT NULL,
  `aid_note_16_home` varchar(95) COLLATE utf8mb4_bin DEFAULT NULL,
  `family_note` varchar(784) COLLATE utf8mb4_bin DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `FK_family_visitdetails` (`family_visit_id`),
  KEY `FK_family_visitdetails2` (`hometype_id`),
  KEY `FK_family_visitdetails3` (`expensestype_6_12_home`),
  KEY `FK_family_visitdetails4` (`aidsource_5_3_home`),
  KEY `FK_family_visitdetails5` (`aidperiod_5_3_home`),
  KEY `FK_family_visitdetails6` (`aidsource_11`),
  KEY `FK_family_visitdetails7` (`aidperiod_11`),
  KEY `FK_family_visitdetails8` (`aidsource_12`),
  KEY `FK_family_visitdetails9` (`aidperiod_12`),
  KEY `FK_family_visitdetails10` (`aidsource_14`),
  KEY `FK_family_visitdetails11` (`aidperiod_14`),
  KEY `FK_family_visitdetails12` (`aidsource_16`),
  KEY `FK_family_visitdetails13` (`aidperiod_16`),
  KEY `FK_family_visitdetails14` (`aidsource_16_home`),
  KEY `FK_family_visitdetails15` (`aidperiod_16_home`),
  KEY `FK_family_visitdetails16` (`aidsource_17_home`),
  KEY `FK_family_visitdetails17` (`aidperiod_17_home`),
  KEY `FK_family_visitdetails24` (`aidsource_19`),
  KEY `FK_family_visitdetails18` (`aidperiod_19`),
  KEY `FK_family_visitdetails19` (`aidsource_20`),
  KEY `FK_family_visitdetails23` (`aidperiod_20`),
  KEY `FK_family_visitdetails20` (`beds_id`),
  KEY `FK_family_visitdetails21` (`aidperiod_30`),
  KEY `FK_family_visitdetails22` (`parish_id_home`),
  KEY `FK_family_visitdetails25` (`aidsource_4`),
  KEY `FK_family_visitdetails26` (`aidperiod_4`),
  KEY `FK_family_visitdetails27` (`livingroom_id`),
  KEY `FK_family_visitdetails28` (`isdisplaced_id`),
  KEY `FK_family_visitdetails29` (`income_relation_id_12`),
  KEY `FK_family_visitdetails30` (`expensestype_6_home2`),
  KEY `FK_family_visitdetails31` (`buildingcondition_1`),
  KEY `FK_family_visitdetails32` (`buildingcondition_2`),
  KEY `FK_family_visitdetails33` (`buildingcondition_3`),
  KEY `FK_family_visitdetails34` (`buildingcondition_5`),
  KEY `FK_family_visitdetails35` (`buildingcondition_8`),
  CONSTRAINT `FK_family_visitdetails1` FOREIGN KEY (`family_visit_id`) REFERENCES `family_visit` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails10` FOREIGN KEY (`aidsource_14`) REFERENCES `aidsource` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails11` FOREIGN KEY (`aidperiod_14`) REFERENCES `aidperiod` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails12` FOREIGN KEY (`aidsource_16`) REFERENCES `aidsource` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails13` FOREIGN KEY (`aidperiod_16`) REFERENCES `aidperiod` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails14` FOREIGN KEY (`aidsource_16_home`) REFERENCES `aidsource` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails15` FOREIGN KEY (`aidperiod_16_home`) REFERENCES `aidperiod` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails16` FOREIGN KEY (`aidsource_17_home`) REFERENCES `aidsource` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails17` FOREIGN KEY (`aidperiod_17_home`) REFERENCES `aidperiod` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails18` FOREIGN KEY (`aidperiod_19`) REFERENCES `aidperiod` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails19` FOREIGN KEY (`aidsource_20`) REFERENCES `aidsource` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails2` FOREIGN KEY (`hometype_id`) REFERENCES `hometype` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails20` FOREIGN KEY (`beds_id`) REFERENCES `beds` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails21` FOREIGN KEY (`aidperiod_30`) REFERENCES `aidperiod` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails22` FOREIGN KEY (`parish_id_home`) REFERENCES `parish` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails23` FOREIGN KEY (`aidperiod_20`) REFERENCES `aidperiod` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails24` FOREIGN KEY (`aidsource_19`) REFERENCES `aidsource` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails25` FOREIGN KEY (`aidsource_4`) REFERENCES `aidsource` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails26` FOREIGN KEY (`aidperiod_4`) REFERENCES `aidperiod` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails27` FOREIGN KEY (`livingroom_id`) REFERENCES `livingroom` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails28` FOREIGN KEY (`isdisplaced_id`) REFERENCES `isdisplaced` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails29` FOREIGN KEY (`income_relation_id_12`) REFERENCES `relation` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails3` FOREIGN KEY (`expensestype_6_12_home`) REFERENCES `expensestype` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails30` FOREIGN KEY (`expensestype_6_home2`) REFERENCES `expensestype` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails31` FOREIGN KEY (`buildingcondition_1`) REFERENCES `buildingconditionstate` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails32` FOREIGN KEY (`buildingcondition_2`) REFERENCES `buildingconditionstate` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails33` FOREIGN KEY (`buildingcondition_3`) REFERENCES `buildingconditionstate` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails34` FOREIGN KEY (`buildingcondition_5`) REFERENCES `buildingconditionstate` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails35` FOREIGN KEY (`buildingcondition_8`) REFERENCES `buildingconditionstate` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails4` FOREIGN KEY (`aidsource_5_3_home`) REFERENCES `aidsource` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails5` FOREIGN KEY (`aidperiod_5_3_home`) REFERENCES `aidperiod` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails6` FOREIGN KEY (`aidsource_11`) REFERENCES `aidsource` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails7` FOREIGN KEY (`aidperiod_11`) REFERENCES `aidperiod` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails8` FOREIGN KEY (`aidsource_12`) REFERENCES `aidsource` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_family_visitdetails9` FOREIGN KEY (`aidperiod_12`) REFERENCES `aidperiod` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `familymembersnumber` (
  `id` int NOT NULL AUTO_INCREMENT,
  `family_id` int DEFAULT NULL,
  `NumberOfBeneficiaries` int DEFAULT NULL,
  `NumberOfAllMembers` int DEFAULT NULL,
  `Note` varchar(255) COLLATE utf8mb4_bin DEFAULT NULL,
  `date` date NOT NULL,
  PRIMARY KEY (`id`),
  KEY `family_id` (`family_id`),
  KEY `idx_familymembersnumber_family` (`family_id`,`date`,`id`),
  CONSTRAINT `FK_familymembersnumber1` FOREIGN KEY (`family_id`) REFERENCES `family` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `familyvisitstate` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(50) COLLATE utf8mb4_bin NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `fataldisease_marks` (
  `id` int NOT NULL AUTO_INCREMENT,
  `numbers` int DEFAULT NULL,
  `mark` float NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `fix_buildingcondition` (
  `family_id` int DEFAULT NULL,
  `family_visit_id` varchar(5) DEFAULT NULL,
  `buildingcondition_1` int DEFAULT NULL,
  `buildingcondition_2` int DEFAULT NULL,
  `buildingcondition_3` int DEFAULT NULL,
  `buildingcondition_5` int DEFAULT NULL,
  `buildingcondition_8` int DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3;

CREATE TABLE `fix_fa_income` (
  `id` int DEFAULT NULL,
  `family_id` int DEFAULT NULL,
  `visit_id` varchar(5) DEFAULT NULL,
  `income_id` int DEFAULT NULL,
  `income_amount` int DEFAULT NULL,
  `income_note` varchar(99) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3;

CREATE TABLE `foodaverage` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(10) COLLATE utf8mb4_bin NOT NULL,
  `name_en` varchar(20) COLLATE utf8mb4_bin NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `goveducation_marks` (
  `id` int NOT NULL AUTO_INCREMENT,
  `numbers` int DEFAULT NULL,
  `mark` float NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `hometype` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(50) COLLATE utf8mb4_bin NOT NULL,
  `mark` float NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `income` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(50) COLLATE utf8mb4_bin NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `income_marks` (
  `id` int NOT NULL AUTO_INCREMENT,
  `MIN` float DEFAULT NULL,
  `MAX` float DEFAULT NULL,
  `income_mark` float NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `isdisplaced` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(50) COLLATE utf8mb4_bin NOT NULL,
  `mark` float NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `livingroom` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(100) COLLATE utf8mb4_bin NOT NULL,
  `mark` float NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `NAME` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `log` (
  `id` int NOT NULL AUTO_INCREMENT,
  `title` varchar(255) COLLATE utf8mb4_bin DEFAULT NULL,
  `affected_id` varchar(50) COLLATE utf8mb4_bin NOT NULL,
  `details` varchar(100) COLLATE utf8mb4_bin NOT NULL,
  `additionaldetails` varchar(100) COLLATE utf8mb4_bin NOT NULL,
  `form_name` varchar(255) COLLATE utf8mb4_bin DEFAULT NULL,
  `query` longtext COLLATE utf8mb4_bin,
  `date` date NOT NULL,
  `user` varchar(255) COLLATE utf8mb4_bin DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `loss` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(50) COLLATE utf8mb4_bin NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `maritalstatus` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(50) COLLATE utf8mb4_bin NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `nationality` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(50) COLLATE utf8mb4_bin NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `needs` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(300) COLLATE utf8mb4_bin NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `nongoveducation_marks` (
  `id` int NOT NULL AUTO_INCREMENT,
  `numbers` int DEFAULT NULL,
  `mark` float NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `numofmembers_marks` (
  `id` int NOT NULL AUTO_INCREMENT,
  `numbers` int DEFAULT NULL,
  `mark` float NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `parish` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(50) COLLATE utf8mb4_bin NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `partner` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_bin NOT NULL,
  `name_en` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `logo` longblob,
  `partnergroup_id` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `partnergroup_id` (`partnergroup_id`),
  CONSTRAINT `FK_partner1` FOREIGN KEY (`partnergroup_id`) REFERENCES `partnergroups` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `partner_distribution` (
  `id` int NOT NULL AUTO_INCREMENT,
  `partner_donor_id` int NOT NULL,
  `distribution_id` int DEFAULT NULL,
  `admincost` float DEFAULT '0',
  `delivered` float DEFAULT '0',
  `listapproved` int NOT NULL DEFAULT '0',
  `recievedmoneyapproved` int NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  KEY `distribution_id` (`distribution_id`),
  KEY `FK_partner_distribution2` (`partner_donor_id`),
  CONSTRAINT `FK_partner_distribution1` FOREIGN KEY (`distribution_id`) REFERENCES `distribution` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_partner_distribution2` FOREIGN KEY (`partner_donor_id`) REFERENCES `partner_donor` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `partner_distribution_date` (
  `id` int NOT NULL AUTO_INCREMENT,
  `partner_distribution_id` int DEFAULT NULL,
  `date` date DEFAULT NULL,
  `time` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `partner_distribution_id` (`partner_distribution_id`),
  CONSTRAINT `FK_partner_distribution_date1` FOREIGN KEY (`partner_distribution_id`) REFERENCES `partner_distribution` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `partner_donor` (
  `id` int NOT NULL AUTO_INCREMENT,
  `partner_id` int NOT NULL,
  `donor_id` int NOT NULL,
  PRIMARY KEY (`id`),
  KEY `FK_partner_donor1` (`donor_id`),
  KEY `FK_partner_donor2` (`partner_id`),
  CONSTRAINT `FK_partner_donor1` FOREIGN KEY (`donor_id`) REFERENCES `donor` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_partner_donor2` FOREIGN KEY (`partner_id`) REFERENCES `partner` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `partnergroups` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `person` (
  `id` int NOT NULL AUTO_INCREMENT,
  `old_id` int DEFAULT NULL,
  `first_name` varchar(17) COLLATE utf8mb4_bin DEFAULT NULL,
  `father_name` varchar(29) COLLATE utf8mb4_bin DEFAULT NULL,
  `last_name` varchar(16) COLLATE utf8mb4_bin DEFAULT NULL,
  `first_name_e` varchar(10) COLLATE utf8mb4_bin DEFAULT NULL,
  `father_name_e` varchar(10) COLLATE utf8mb4_bin DEFAULT NULL,
  `last_name_e` varchar(10) COLLATE utf8mb4_bin DEFAULT NULL,
  `DOB` date DEFAULT NULL,
  `sex_id` int DEFAULT NULL,
  `nationality_id` int DEFAULT NULL,
  `national_Number` varchar(14) COLLATE utf8mb4_bin DEFAULT NULL,
  `isBeneficiary` int NOT NULL DEFAULT '0',
  `isEducated` int DEFAULT NULL,
  `education_id` int DEFAULT NULL,
  `educationnote` varchar(40) COLLATE utf8mb4_bin DEFAULT NULL,
  `educationfield_id` int DEFAULT NULL,
  `educationtype_id` int DEFAULT NULL,
  `education_id_2` int DEFAULT NULL,
  `educationnote2` varchar(40) COLLATE utf8mb4_bin DEFAULT NULL,
  `educationfield_id_2` int DEFAULT NULL,
  `educationtype_id_2` int DEFAULT NULL,
  `Note` varchar(200) COLLATE utf8mb4_bin DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `FK_person1` (`sex_id`),
  KEY `FK_person2` (`nationality_id`),
  KEY `FK_person5` (`educationtype_id`),
  KEY `FK_person6` (`educationtype_id_2`),
  KEY `FK_person7` (`education_id`),
  KEY `FK_person8` (`education_id_2`),
  KEY `FK_person3` (`educationfield_id`),
  KEY `FK_person4` (`educationfield_id_2`),
  CONSTRAINT `FK_person1` FOREIGN KEY (`sex_id`) REFERENCES `sex` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person2` FOREIGN KEY (`nationality_id`) REFERENCES `nationality` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person3` FOREIGN KEY (`educationfield_id`) REFERENCES `educationfield` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person4` FOREIGN KEY (`educationfield_id_2`) REFERENCES `educationfield` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person5` FOREIGN KEY (`educationtype_id`) REFERENCES `educationtype` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person6` FOREIGN KEY (`educationtype_id_2`) REFERENCES `educationtype` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person7` FOREIGN KEY (`education_id`) REFERENCES `education` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person8` FOREIGN KEY (`education_id_2`) REFERENCES `education` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `person_disease` (
  `id` int NOT NULL AUTO_INCREMENT,
  `person_id` int DEFAULT NULL,
  `visit_id` int NOT NULL,
  `disease_id` int DEFAULT NULL,
  `disease_Note` varchar(137) COLLATE utf8mb4_bin DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `FK_person_disease1` (`person_id`),
  KEY `FK_person_disease2` (`disease_id`),
  KEY `FK_person_disease3` (`visit_id`),
  CONSTRAINT `FK_person_disease1` FOREIGN KEY (`person_id`) REFERENCES `person` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `FK_person_disease2` FOREIGN KEY (`disease_id`) REFERENCES `disease` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_disease3` FOREIGN KEY (`visit_id`) REFERENCES `family_visit` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `person_family` (
  `id` int NOT NULL AUTO_INCREMENT,
  `family_id` int NOT NULL,
  `person_id` int NOT NULL,
  `relation_id` int NOT NULL,
  `isReceiver` int NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_person_family` (`family_id`,`person_id`),
  KEY `FK_person_family1` (`family_id`),
  KEY `FK_person_family2` (`person_id`),
  KEY `FK_person_family3` (`relation_id`),
  KEY `idx_person_family_family` (`family_id`),
  KEY `idx_person_family_receiver` (`isReceiver`),
  CONSTRAINT `FK_person_family1` FOREIGN KEY (`family_id`) REFERENCES `family` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `FK_person_family2` FOREIGN KEY (`person_id`) REFERENCES `person` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `FK_person_family3` FOREIGN KEY (`relation_id`) REFERENCES `relation` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `person_maritalstatus` (
  `id` int NOT NULL AUTO_INCREMENT,
  `person_id` int NOT NULL,
  `maritalstatus_id` int NOT NULL,
  `date` date DEFAULT NULL,
  `current_state` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `person_id` (`person_id`),
  KEY `FK_person_state3` (`maritalstatus_id`),
  CONSTRAINT ` person_maritalstatus1` FOREIGN KEY (`maritalstatus_id`) REFERENCES `maritalstatus` (`id`) ON UPDATE CASCADE,
  CONSTRAINT ` person_maritalstatus2` FOREIGN KEY (`person_id`) REFERENCES `person` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `person_mp_aid` (
  `id` int NOT NULL AUTO_INCREMENT,
  `person_id` int DEFAULT NULL,
  `visit_id` int NOT NULL,
  `mp_fundyear` int DEFAULT NULL,
  `aidsource_5_mp` int DEFAULT NULL,
  `aid_amount_5_mp` int DEFAULT NULL,
  `aidperiod_5_mp` int DEFAULT NULL,
  `aidsource_17_mp` int DEFAULT NULL,
  `aid_amount_17_mp` int DEFAULT NULL,
  `aidperiod_17_mp` int DEFAULT NULL,
  `aidsource_22_mp` int DEFAULT NULL,
  `aid_amount_22_mp` int DEFAULT NULL,
  `aidperiod_22_mp` int DEFAULT NULL,
  `expenses_amount_12_mp` int DEFAULT NULL,
  `expensestype_12_mp` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `FK_person_mp_aid1` (`person_id`),
  KEY `FK_person_mp_aid2` (`visit_id`),
  KEY `FK_person_mp_aid3` (`aidperiod_5_mp`),
  KEY `FK_person_mp_aid4` (`aidperiod_17_mp`),
  KEY `FK_person_mp_aid5` (`aidperiod_22_mp`),
  KEY `FK_person_mp_aid6` (`aidsource_5_mp`),
  KEY `FK_person_mp_aid7` (`aidsource_17_mp`),
  KEY `FK_person_mp_aid8` (`aidsource_22_mp`),
  KEY `FK_person_mp_aid9` (`expensestype_12_mp`),
  CONSTRAINT `FK_person_mp_aid1` FOREIGN KEY (`person_id`) REFERENCES `person` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `FK_person_mp_aid2` FOREIGN KEY (`visit_id`) REFERENCES `family_visit` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `FK_person_mp_aid3` FOREIGN KEY (`aidperiod_5_mp`) REFERENCES `aidperiod` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_mp_aid4` FOREIGN KEY (`aidperiod_17_mp`) REFERENCES `aidperiod` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_mp_aid5` FOREIGN KEY (`aidperiod_22_mp`) REFERENCES `aidperiod` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_mp_aid6` FOREIGN KEY (`aidsource_5_mp`) REFERENCES `aidsource` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_mp_aid7` FOREIGN KEY (`aidsource_17_mp`) REFERENCES `aidsource` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_mp_aid8` FOREIGN KEY (`aidsource_22_mp`) REFERENCES `aidsource` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_mp_aid9` FOREIGN KEY (`expensestype_12_mp`) REFERENCES `expensestype` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `person_state` (
  `id` int NOT NULL AUTO_INCREMENT,
  `family_id` int NOT NULL,
  `person_id` int NOT NULL,
  `personstate_id` int DEFAULT NULL,
  `personstate_year` varchar(200) COLLATE utf8mb4_bin DEFAULT NULL,
  `personstate_address` varchar(200) COLLATE utf8mb4_bin NOT NULL,
  `stateaddress_id` int NOT NULL,
  `aidsource_29` int DEFAULT NULL,
  `aid_amount_29` int DEFAULT NULL,
  `aidperiod_29` int DEFAULT NULL,
  `aid_note_29` varchar(200) COLLATE utf8mb4_bin DEFAULT NULL,
  `date` date DEFAULT NULL,
  `current_state` int DEFAULT NULL,
  `State_Note` text COLLATE utf8mb4_bin NOT NULL,
  PRIMARY KEY (`id`),
  KEY `personstate_id` (`personstate_id`),
  KEY `person_id` (`person_id`),
  KEY `FK_person_state3` (`family_id`),
  KEY `FK_person_state4` (`aidsource_29`),
  KEY `FK_person_state5` (`aidperiod_29`),
  CONSTRAINT `FK_person_state1` FOREIGN KEY (`person_id`) REFERENCES `person` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `FK_person_state2` FOREIGN KEY (`personstate_id`) REFERENCES `personstate` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_state3` FOREIGN KEY (`family_id`) REFERENCES `family` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `FK_person_state4` FOREIGN KEY (`aidsource_29`) REFERENCES `aidsource` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_state5` FOREIGN KEY (`aidperiod_29`) REFERENCES `aidperiod` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `person_visitdetails` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `person_id` int NOT NULL,
  `family_visit_id` int NOT NULL,
  `hasdisease` int DEFAULT NULL,
  `haschronic_medicine` int DEFAULT NULL,
  `expenses_amount_9` int DEFAULT NULL,
  `expensestype_9` int DEFAULT NULL,
  `haschronic_medicine_aid` int DEFAULT NULL,
  `aidsource_21` int DEFAULT NULL,
  `aid_amount_21` int DEFAULT NULL,
  `aidperiod_21` int DEFAULT NULL,
  `aid_1` int DEFAULT NULL,
  `aidsource_1` int DEFAULT NULL,
  `aid_amount_1` int DEFAULT NULL,
  `aidperiod_1` int DEFAULT NULL,
  `aid_13` int DEFAULT NULL,
  `aidsource_13` int DEFAULT NULL,
  `aid_amount_13` int DEFAULT NULL,
  `aidperiod_13` int DEFAULT NULL,
  `operation_name_2` varchar(93) COLLATE utf8mb4_bin DEFAULT NULL,
  `operation_value_2` int DEFAULT NULL,
  `operation_name_1` varchar(83) COLLATE utf8mb4_bin DEFAULT NULL,
  `operation_value_1` int DEFAULT NULL,
  `expenses_amount_5` int DEFAULT NULL,
  `expensestype_5` int DEFAULT NULL,
  `aid_8` int DEFAULT NULL,
  `aidsource_8` int DEFAULT NULL,
  `aid_amount_8` int DEFAULT NULL,
  `aidperiod_8` int DEFAULT NULL,
  `expenses_amount_4` int DEFAULT NULL,
  `expensestype_4` int DEFAULT NULL,
  `aid_6` int DEFAULT NULL,
  `aidsource_6` int DEFAULT NULL,
  `aid_amount_6` int DEFAULT NULL,
  `aidperiod_6` int DEFAULT NULL,
  `expenses_amount_24` int DEFAULT NULL,
  `expensestype_24` int DEFAULT NULL,
  `haswork` int DEFAULT NULL,
  `hasmicroproject` int DEFAULT NULL,
  `aid_10` int DEFAULT NULL,
  `aidsource_10` int DEFAULT NULL,
  `aid_amount_10` int DEFAULT NULL,
  `aidperiod_10` int DEFAULT NULL,
  `isStudent` int DEFAULT NULL,
  `expenses_amount_8` int DEFAULT NULL,
  `expensestype_8` int DEFAULT NULL,
  `expenses_amount_2` int DEFAULT NULL,
  `expensestype_2` int DEFAULT NULL,
  `aidsource_2` int DEFAULT NULL,
  `aid_amount_2` int DEFAULT NULL,
  `aidperiod_2` int DEFAULT NULL,
  `aidsource_23` int DEFAULT NULL,
  `aid_amount_23` int DEFAULT NULL,
  `aidperiod_23` int DEFAULT NULL,
  `person_note` varchar(281) COLLATE utf8mb4_bin DEFAULT NULL,
  `needs/0` int DEFAULT NULL,
  `needs/1` int DEFAULT NULL,
  `needs/2` int DEFAULT NULL,
  `needs/3` int DEFAULT NULL,
  `needs/4` int DEFAULT NULL,
  `needs/5` int DEFAULT NULL,
  `needs/6` int DEFAULT NULL,
  `needs/7` int DEFAULT NULL,
  `needs/8` int DEFAULT NULL,
  `needs/9` int DEFAULT NULL,
  `needs/10` int DEFAULT NULL,
  `needs/11` int DEFAULT NULL,
  `needs/12` int DEFAULT NULL,
  `needs_special_courses` varchar(80) COLLATE utf8mb4_bin DEFAULT NULL,
  `needs_note` varchar(10) COLLATE utf8mb4_bin DEFAULT NULL,
  `note` varchar(10) COLLATE utf8mb4_bin DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `FK_person_visitdetails1` (`person_id`),
  KEY `FK_person_visitdetails2` (`family_visit_id`),
  KEY `FK_person_visitdetails3` (`aidperiod_1`),
  KEY `FK_person_visitdetails4` (`aidperiod_2`),
  KEY `FK_person_visitdetails5` (`aidperiod_6`),
  KEY `FK_person_visitdetails6` (`aidperiod_8`),
  KEY `FK_person_visitdetails7` (`aidperiod_10`),
  KEY `FK_person_visitdetails8` (`aidperiod_13`),
  KEY `FK_person_visitdetails9` (`aidperiod_21`),
  KEY `FK_person_visitdetails10` (`aidperiod_23`),
  KEY `FK_person_visitdetails12` (`aidsource_1`),
  KEY `FK_person_visitdetails13` (`aidsource_2`),
  KEY `FK_person_visitdetails15` (`aidsource_8`),
  KEY `FK_person_visitdetails16` (`aidsource_10`),
  KEY `FK_person_visitdetails17` (`aidsource_13`),
  KEY `FK_person_visitdetails18` (`aidsource_21`),
  KEY `FK_person_visitdetails19` (`aidsource_23`),
  KEY `FK_person_visitdetails21` (`needs/0`),
  KEY `FK_person_visitdetails22` (`needs/1`),
  KEY `FK_person_visitdetails23` (`needs/2`),
  KEY `FK_person_visitdetails24` (`needs/3`),
  KEY `FK_person_visitdetails25` (`needs/4`),
  KEY `FK_person_visitdetails26` (`needs/5`),
  KEY `FK_person_visitdetails27` (`needs/6`),
  KEY `FK_person_visitdetails28` (`needs/7`),
  KEY `FK_person_visitdetails29` (`needs/8`),
  KEY `FK_person_visitdetails30` (`needs/9`),
  KEY `FK_person_visitdetails31` (`needs/10`),
  KEY `FK_person_visitdetails32` (`needs/11`),
  KEY `FK_person_visitdetails33` (`needs/12`),
  KEY `FK_person_visitdetails34` (`expensestype_2`),
  KEY `FK_person_visitdetails35` (`expensestype_4`),
  KEY `FK_person_visitdetails36` (`expensestype_5`),
  KEY `FK_person_visitdetails37` (`expensestype_8`),
  KEY `FK_person_visitdetails38` (`expensestype_9`),
  KEY `FK_person_visitdetails39` (`expensestype_24`),
  KEY `FK_person_visitdetails14` (`aidsource_6`),
  CONSTRAINT `FK_person_visitdetails1` FOREIGN KEY (`person_id`) REFERENCES `person` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails10` FOREIGN KEY (`aidperiod_23`) REFERENCES `aidperiod` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails12` FOREIGN KEY (`aidsource_1`) REFERENCES `aidsource` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails13` FOREIGN KEY (`aidsource_2`) REFERENCES `aidsource` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails14` FOREIGN KEY (`aidsource_6`) REFERENCES `aidsource` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails15` FOREIGN KEY (`aidsource_8`) REFERENCES `aidsource` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails16` FOREIGN KEY (`aidsource_10`) REFERENCES `aidsource` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails17` FOREIGN KEY (`aidsource_13`) REFERENCES `aidsource` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails18` FOREIGN KEY (`aidsource_21`) REFERENCES `aidsource` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails19` FOREIGN KEY (`aidsource_23`) REFERENCES `aidsource` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails2` FOREIGN KEY (`family_visit_id`) REFERENCES `family_visit` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails21` FOREIGN KEY (`needs/0`) REFERENCES `needs` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails22` FOREIGN KEY (`needs/1`) REFERENCES `needs` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails23` FOREIGN KEY (`needs/2`) REFERENCES `needs` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails24` FOREIGN KEY (`needs/3`) REFERENCES `needs` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails25` FOREIGN KEY (`needs/4`) REFERENCES `needs` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails26` FOREIGN KEY (`needs/5`) REFERENCES `needs` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails27` FOREIGN KEY (`needs/6`) REFERENCES `needs` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails28` FOREIGN KEY (`needs/7`) REFERENCES `needs` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails29` FOREIGN KEY (`needs/8`) REFERENCES `needs` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails3` FOREIGN KEY (`aidperiod_1`) REFERENCES `aidperiod` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails30` FOREIGN KEY (`needs/9`) REFERENCES `needs` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails31` FOREIGN KEY (`needs/10`) REFERENCES `needs` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails32` FOREIGN KEY (`needs/11`) REFERENCES `needs` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails33` FOREIGN KEY (`needs/12`) REFERENCES `needs` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails34` FOREIGN KEY (`expensestype_2`) REFERENCES `expensestype` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails35` FOREIGN KEY (`expensestype_4`) REFERENCES `expensestype` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails36` FOREIGN KEY (`expensestype_5`) REFERENCES `expensestype` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails37` FOREIGN KEY (`expensestype_8`) REFERENCES `expensestype` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails38` FOREIGN KEY (`expensestype_9`) REFERENCES `expensestype` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails39` FOREIGN KEY (`expensestype_24`) REFERENCES `expensestype` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails4` FOREIGN KEY (`aidperiod_2`) REFERENCES `aidperiod` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails5` FOREIGN KEY (`aidperiod_6`) REFERENCES `aidperiod` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails6` FOREIGN KEY (`aidperiod_8`) REFERENCES `aidperiod` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails7` FOREIGN KEY (`aidperiod_10`) REFERENCES `aidperiod` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails8` FOREIGN KEY (`aidperiod_13`) REFERENCES `aidperiod` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_visitdetails9` FOREIGN KEY (`aidperiod_21`) REFERENCES `aidperiod` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `person_workexp` (
  `id` int NOT NULL AUTO_INCREMENT,
  `person_id` int DEFAULT NULL,
  `visit_id` int NOT NULL,
  `workexp_id` int DEFAULT NULL,
  `workposition_id` int DEFAULT NULL,
  `workexpamount` int DEFAULT NULL,
  `worktype_id` int DEFAULT NULL,
  `experience_id` int DEFAULT NULL,
  `workfor_id` int DEFAULT NULL,
  `workname` varchar(119) COLLATE utf8mb4_bin DEFAULT NULL,
  `workplace_id` int DEFAULT NULL,
  `expenses_amount_6` int DEFAULT NULL,
  `expensestype_6` int DEFAULT NULL,
  `workexpnote` varchar(271) COLLATE utf8mb4_bin DEFAULT NULL,
  `expenses_7` int DEFAULT NULL,
  `expenses_amount_7` int DEFAULT NULL,
  `expensesAmperNumber_7` int DEFAULT NULL,
  `expenses_15` int DEFAULT NULL,
  `expenses_amount_15` int DEFAULT NULL,
  `expensestype_15` int DEFAULT NULL,
  `expenses_16` int DEFAULT NULL,
  `expenses_amount_16` int DEFAULT NULL,
  `expensestype_16` int DEFAULT NULL,
  `expenses_17` int DEFAULT NULL,
  `expenses_amount_17` int DEFAULT NULL,
  `expensestype_17` int DEFAULT NULL,
  `expenses_23` int DEFAULT NULL,
  `expenses_amount_23` int DEFAULT NULL,
  `expensestype_23` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `FK_person_workexp1` (`person_id`),
  KEY `FK_person_workexp2` (`workexp_id`),
  KEY `FK_person_workexp3` (`workfor_id`),
  KEY `FK_person_workexp4` (`workposition_id`),
  KEY `FK_person_workexp5` (`workplace_id`),
  KEY `FK_person_workexp6` (`worktype_id`),
  KEY `FK_person_workexp7` (`experience_id`),
  KEY `FK_person_workexp8` (`visit_id`),
  KEY `FK_person_workexp9` (`expensestype_6`),
  KEY `FK_person_workexp10` (`expensestype_15`),
  KEY `FK_person_workexp11` (`expensestype_16`),
  KEY `FK_person_workexp12` (`expensestype_17`),
  KEY `FK_person_workexp13` (`expensestype_23`),
  CONSTRAINT `FK_person_workexp1` FOREIGN KEY (`person_id`) REFERENCES `person` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `FK_person_workexp10` FOREIGN KEY (`expensestype_15`) REFERENCES `expensestype` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_workexp11` FOREIGN KEY (`expensestype_16`) REFERENCES `expensestype` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_workexp12` FOREIGN KEY (`expensestype_17`) REFERENCES `expensestype` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_workexp13` FOREIGN KEY (`expensestype_23`) REFERENCES `expensestype` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_workexp2` FOREIGN KEY (`workexp_id`) REFERENCES `workexp` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_workexp3` FOREIGN KEY (`workfor_id`) REFERENCES `workfor` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_workexp4` FOREIGN KEY (`workposition_id`) REFERENCES `workposition` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_workexp5` FOREIGN KEY (`workplace_id`) REFERENCES `workplace` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_workexp6` FOREIGN KEY (`worktype_id`) REFERENCES `work_type` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_workexp7` FOREIGN KEY (`experience_id`) REFERENCES `experience` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `FK_person_workexp8` FOREIGN KEY (`visit_id`) REFERENCES `family_visit` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `FK_person_workexp9` FOREIGN KEY (`expensestype_6`) REFERENCES `expensestype` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `personstate` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `type` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(50) COLLATE utf8mb4_bin NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `relation` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(50) COLLATE utf8mb4_bin NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `role` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `savings_marks` (
  `id` int NOT NULL AUTO_INCREMENT,
  `NumOfMembers` int DEFAULT NULL,
  `MIN` double DEFAULT NULL,
  `MAX` double DEFAULT NULL,
  `mark` float NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `segmentsgroup` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `IsDefault` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `segmentsgroup_details` (
  `id` int NOT NULL AUTO_INCREMENT,
  `segmentsgroup_id` int DEFAULT NULL,
  `NumberOfMembers` int DEFAULT NULL,
  `amount` float DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `segmentsgroup_id` (`segmentsgroup_id`),
  CONSTRAINT `FK_segmentsgroup_details1` FOREIGN KEY (`segmentsgroup_id`) REFERENCES `segmentsgroup` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `sellingfurniture_marks` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `mark` float NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `sex` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(50) COLLATE utf8mb4_bin NOT NULL,
  `mark` float NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `signature_list` (
  `id` int NOT NULL AUTO_INCREMENT,
  `partner_distribution_id` int DEFAULT NULL,
  `family_id` int DEFAULT NULL,
  `NumberOfBeneficiaries` int NOT NULL,
  `RecievedMoney` int NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  KEY `partner_distribution_id` (`partner_distribution_id`),
  KEY `family_id` (`family_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `soldier_marks` (
  `id` int NOT NULL AUTO_INCREMENT,
  `numbers` int DEFAULT NULL,
  `mark` float NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `stateaddress` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(255) COLLATE utf8mb4_bin DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `name` (`name`(191)),
  KEY `id` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `street` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(50) COLLATE utf8mb4_bin NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `students_marks` (
  `id` int NOT NULL AUTO_INCREMENT,
  `numbers` int DEFAULT NULL,
  `mark` float NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `t20` (
  `family_id` int DEFAULT NULL,
  `person_id` int DEFAULT NULL,
  `visit_id` int DEFAULT '0',
  `visit_name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `Person_Work_Need_level` decimal(13,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `t21` (
  `Family_ID` int DEFAULT '0',
  `Family_Code` varchar(5) COLLATE utf8mb4_bin NOT NULL,
  `Parish` varchar(50) COLLATE utf8mb4_bin NOT NULL,
  `Visit_ID` int NOT NULL DEFAULT '0',
  `Visit_Name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `Num_of_Members` bigint DEFAULT NULL,
  `Num_of_WithDesies` bigint DEFAULT NULL,
  `Num_of_WithFatalorDisability` bigint DEFAULT NULL,
  `isMedical_Box` int DEFAULT NULL,
  `isMedical_Value` int DEFAULT NULL,
  `Food_Avg` varchar(13) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `isFood_Basket` int NOT NULL,
  `Food_Basket_Aidperiod` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  `isMeal` int NOT NULL,
  `Num_of_Workers` bigint DEFAULT NULL,
  `Num_of_Educated` bigint DEFAULT NULL,
  `Num_of_Students` bigint DEFAULT NULL,
  `Num_of_PrivateSchools` bigint DEFAULT NULL,
  `Num_of_PuplicSchools` bigint DEFAULT NULL,
  `Home_Type` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `Rent_Amount` int NOT NULL,
  `Rent_Period` varchar(100) COLLATE utf8mb4_bin NOT NULL,
  `Num_of_Heirs` int NOT NULL,
  `Num_of_Rooms` int NOT NULL,
  `Refrigerator` varchar(13) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `Washing_Machine` varchar(13) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `Oven` varchar(13) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `Num_of_ConditioningDevices` bigint DEFAULT NULL,
  `Beds` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  `LivingRoom` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  `Humidity` int DEFAULT NULL,
  `Broken_Windows` int DEFAULT NULL,
  `Broken_walls` int DEFAULT NULL,
  `Bad_Elec` int DEFAULT NULL,
  `Bad_Water` int DEFAULT NULL,
  `isSelling_House_Appliances` varchar(3) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `isMain_House_Appliances` varchar(3) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `isUnwanted_House_Appliances` varchar(3) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `Num_of_Cars` bigint DEFAULT NULL,
  `Num_of_Houses` bigint DEFAULT NULL,
  `Num_of_Workplaces` bigint DEFAULT NULL,
  `Num_of_Lands` bigint DEFAULT NULL,
  `Num_of_Factories` bigint DEFAULT NULL,
  `isSolar_Power` int DEFAULT NULL,
  `isBattery` int DEFAULT NULL,
  `isAmps` int DEFAULT NULL,
  `Num_of_Amps` int NOT NULL,
  `isElectricity` int DEFAULT NULL,
  `Num_of_Lazy` bigint DEFAULT NULL,
  `ReceiverAge` int NOT NULL,
  `Husband/Wife_Age` int NOT NULL,
  `Income_Work` double(17,0) NOT NULL,
  `Income_Retirement_Salary` decimal(32,0) NOT NULL,
  `Income_Rented_House` decimal(32,0) NOT NULL,
  `Income_Financial_relation_Aid` decimal(13,0) NOT NULL,
  `Expenses_Medicine` decimal(33,0) NOT NULL,
  `Expenses_Study_Fees` decimal(33,0) NOT NULL,
  `Expenses_Diapers` decimal(33,0) NOT NULL,
  `Expenses_Milk` decimal(33,0) NOT NULL,
  `Expenses_Amps` bigint NOT NULL,
  `Expenses_Work_Amps` decimal(38,0) NOT NULL,
  `Expenses_Family_Transportation` int NOT NULL,
  `Expenses_Study_Transportion` decimal(33,0) NOT NULL,
  `Expenses_House_Rent` decimal(11,0) NOT NULL,
  `Expenses_Work_Rent` decimal(33,0) NOT NULL,
  `Expenses_Work_Electricity` decimal(33,0) NOT NULL,
  `Expenses_Work_Solar` decimal(33,0) NOT NULL,
  `Expenses_Work_Gen` decimal(33,0) NOT NULL,
  `Expenses_Work_Bat` decimal(33,0) NOT NULL,
  `Expenses_Car_Fule` decimal(33,0) NOT NULL,
  `Expenses_Cleaning_Materials` int NOT NULL,
  `Expenses_Phone` int NOT NULL,
  `Expenses_Water` int NOT NULL,
  `Expenses_Smoking` int NOT NULL,
  `Expenses_Pets` int NOT NULL,
  `Expenses_Other` int NOT NULL,
  `Expenses_Food` decimal(8,0) NOT NULL,
  `Expenses_Credits` decimal(11,0) NOT NULL,
  `Saving` varchar(14) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `t22` (
  `Family_ID` int DEFAULT '0',
  `Visit_ID` int NOT NULL DEFAULT '0',
  `Visit_Name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `Total_Income` double(17,0) NOT NULL,
  `Total_Expenses` decimal(56,0) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `t23` (
  `Family_ID` int DEFAULT '0',
  `Family_Code` varchar(5) COLLATE utf8mb4_bin NOT NULL,
  `Visit_ID` int NOT NULL DEFAULT '0',
  `Visit_Name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `Parish` varchar(50) COLLATE utf8mb4_bin NOT NULL,
  `Num_of_WithDesies` bigint DEFAULT NULL,
  `WithDesies_Mark` decimal(4,3) NOT NULL,
  `Num_of_WithFatalorDisability` bigint DEFAULT NULL,
  `WithFatalorDisability_Mark` decimal(4,3) NOT NULL,
  `isMedical_Value` int DEFAULT NULL,
  `isMedical_Box` int DEFAULT NULL,
  `Medical_Aid_Mark` decimal(5,3) NOT NULL,
  `Food_Avg` varchar(13) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `Food_Avg_Mark` decimal(4,3) NOT NULL,
  `Food_Basket_Aidperiod` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  `isFood_Basket` int NOT NULL,
  `isMeal` int NOT NULL,
  `Food_Basket_Mark` decimal(5,3) DEFAULT NULL,
  `Meal_Mark` decimal(5,3) NOT NULL,
  `Num_of_Workers` bigint DEFAULT NULL,
  `Num_of_Members` bigint DEFAULT NULL,
  `Workers_Mark` decimal(4,3) NOT NULL,
  `WorkType_Avg_Mark` decimal(16,4) DEFAULT NULL,
  `Num_of_Educated` bigint DEFAULT NULL,
  `Educated_Mark` decimal(4,3) NOT NULL,
  `Num_of_Students` bigint DEFAULT NULL,
  `Students_Mark` decimal(4,3) NOT NULL,
  `Num_of_PuplicSchools` bigint DEFAULT NULL,
  `PuplicSchools_Students_Mark` decimal(4,3) NOT NULL,
  `Num_of_PrivateSchools` bigint DEFAULT NULL,
  `PrivateSchools_Students_Mark` decimal(5,3) NOT NULL,
  `Home_Type` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `Num_of_Heirs` int NOT NULL,
  `Home_Type_Mark` decimal(4,3) NOT NULL,
  `Num_of_Rooms` int NOT NULL,
  `Rooms_Mark` decimal(4,3) NOT NULL,
  `Refrigerator` varchar(13) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `Refrigerator_Mark` decimal(4,3) NOT NULL,
  `Washing_Machine` varchar(13) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `Washing_Machine_Mark` decimal(4,3) NOT NULL,
  `Oven` varchar(13) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `Oven_Mark` decimal(4,3) NOT NULL,
  `Num_of_ConditioningDevices` bigint DEFAULT NULL,
  `ConditioningDevices_Mark` decimal(4,3) NOT NULL,
  `Beds` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  `Beds_Mark` decimal(4,3) NOT NULL,
  `livingroom` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  `livingroom_Mark` decimal(4,3) NOT NULL,
  `Humidity` int DEFAULT NULL,
  `Humidity_Mark` decimal(4,3) NOT NULL,
  `Broken_Windows` int DEFAULT NULL,
  `Broken_Windows_Mark` decimal(4,3) NOT NULL,
  `Broken_walls` int DEFAULT NULL,
  `Broken_walls_Mark` decimal(4,3) NOT NULL,
  `Bad_Elec` int DEFAULT NULL,
  `Bad_Elec_Mark` decimal(4,3) NOT NULL,
  `Bad_Water` int DEFAULT NULL,
  `Bad_Water_Mark` decimal(4,3) NOT NULL,
  `isSelling_House_Appliances` varchar(3) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `isMain_House_Appliances` varchar(3) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `isUnwanted_House_Appliances` varchar(3) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `Selling_Main_House_Appliances_Mark` decimal(4,3) NOT NULL,
  `Selling_Unwanted_House_Appliances_Mark` decimal(4,3) NOT NULL,
  `Num_of_Cars` bigint DEFAULT NULL,
  `Cars_Mark` decimal(5,3) NOT NULL,
  `Num_of_Houses` bigint DEFAULT NULL,
  `Houses_Mark` decimal(5,3) NOT NULL,
  `Num_of_Workplaces` bigint DEFAULT NULL,
  `Workplaces_Mark` decimal(5,3) NOT NULL,
  `Num_of_Lands` bigint DEFAULT NULL,
  `Lands_Mark` decimal(5,3) NOT NULL,
  `Num_of_Factories` bigint DEFAULT NULL,
  `Factories_Mark` decimal(5,3) NOT NULL,
  `Total_Income` double(17,0) DEFAULT NULL,
  `Total_Expenses` decimal(56,0) DEFAULT NULL,
  `I/E_Mark` decimal(4,3) NOT NULL,
  `Saving` varchar(14) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `Saving_Mark` decimal(5,3) NOT NULL,
  `isSolar_Power` int DEFAULT NULL,
  `Solar_Power_Mark` decimal(4,3) NOT NULL,
  `isBattery` int DEFAULT NULL,
  `Battery_Mark` decimal(4,3) NOT NULL,
  `isAmps` int DEFAULT NULL,
  `Num_of_Amps` int NOT NULL,
  `Amps_Mark` decimal(6,3) NOT NULL,
  `isElectricity` int DEFAULT NULL,
  `Electricity_Mark` decimal(4,3) NOT NULL,
  `Num_of_Lazy` bigint DEFAULT NULL,
  `Lazy_Mark` decimal(25,3) NOT NULL,
  `ReceiverAge` int NOT NULL,
  `Husband/Wife_Age` int NOT NULL,
  `Young_Mark` decimal(5,3) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `t5` (
  `id` int NOT NULL AUTO_INCREMENT,
  `partner_distribution_id` int NOT NULL DEFAULT '0',
  `distribution_id` int DEFAULT '0',
  `partner_id` int DEFAULT '0',
  `الشريك` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `listapproved` int NOT NULL DEFAULT '0',
  `max_date` date DEFAULT NULL,
  `recievedmoneyapproved` int NOT NULL DEFAULT '0',
  `donor_id` int DEFAULT NULL,
  `partner_donor_id` int NOT NULL,
  `اسم التوزيعة` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `اسم الممول` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `Month` varchar(9) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `Year` int DEFAULT NULL,
  `تاريخ التوزيعة` mediumtext COLLATE utf8mb4_bin,
  `العائلات` bigint DEFAULT NULL,
  `العائلات المستلمة` bigint DEFAULT NULL,
  `العائلات غير المستلمة` bigint DEFAULT NULL,
  `المبلغ الواجب توزيعه للعائلات` double DEFAULT NULL,
  `المبالغ الإدارية` float DEFAULT '0',
  `ToBeDelevered` int NOT NULL,
  `المبلغ المسلم للكنيسة` float DEFAULT '0',
  `المبلغ الموزع للعائلات` double DEFAULT NULL,
  `المبلغ المتبقي من كل توزيعة` double DEFAULT NULL,
  `المبلغ المتبقي` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `tmarks` (
  `Family_ID` int DEFAULT '0',
  `Family_Code` varchar(5) COLLATE utf8mb4_bin NOT NULL,
  `Visit_ID` int NOT NULL DEFAULT '0',
  `Visit_Name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `Parish` varchar(50) COLLATE utf8mb4_bin NOT NULL,
  `Num_of_Members` bigint DEFAULT NULL,
  `Num_of_WithDesies` bigint DEFAULT NULL,
  `WithDesies_Mark` decimal(4,3) NOT NULL,
  `Num_of_WithFatalorDisability` bigint DEFAULT NULL,
  `WithFatalorDisability_Mark` decimal(4,3) NOT NULL,
  `isMedical_Value` int DEFAULT NULL,
  `isMedical_Box` int DEFAULT NULL,
  `Medical_Aid_Mark` decimal(5,3) NOT NULL,
  `Helth_Max_Need_Mark` decimal(6,3) NOT NULL,
  `Food_Avg` varchar(13) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `Food_Avg_Mark` decimal(4,3) NOT NULL,
  `isFood_Basket` int NOT NULL,
  `Food_Basket_Aidperiod` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  `Food_Basket_Mark` decimal(5,3) DEFAULT NULL,
  `isMeal` int NOT NULL,
  `Meal_Mark` decimal(5,3) NOT NULL,
  `Food_Need_Mark` decimal(7,3) DEFAULT NULL,
  `Num_of_Workers` bigint DEFAULT NULL,
  `Workers_Mark` decimal(4,3) NOT NULL,
  `WorkType_Avg_Mark` decimal(16,4) DEFAULT NULL,
  `Work_Need_Mark` decimal(17,4) DEFAULT NULL,
  `Num_of_Educated` bigint DEFAULT NULL,
  `Educated_Mark` decimal(4,3) NOT NULL,
  `Num_of_Students` bigint DEFAULT NULL,
  `Students_Mark` decimal(4,3) NOT NULL,
  `Num_of_PuplicSchools` bigint DEFAULT NULL,
  `PuplicSchools_Students_Mark` decimal(4,3) NOT NULL,
  `Num_of_PrivateSchools` bigint DEFAULT NULL,
  `PrivateSchools_Students_Mark` decimal(5,3) NOT NULL,
  `Education_Avg_Need_Mark` decimal(9,4) DEFAULT NULL,
  `Home_Type` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `Num_of_Heirs` int NOT NULL,
  `Home_Type_Mark` decimal(4,3) NOT NULL,
  `Num_of_Rooms` int NOT NULL,
  `Rooms_Mark` decimal(4,3) NOT NULL,
  `HomeType_Avg_Mark` decimal(7,4) DEFAULT NULL,
  `Refrigerator` varchar(13) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `Refrigerator_Mark` decimal(4,3) NOT NULL,
  `Washing_Machine` varchar(13) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `Washing_Machine_Mark` decimal(4,3) NOT NULL,
  `Oven` varchar(13) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `Oven_Mark` decimal(4,3) NOT NULL,
  `Num_of_ConditioningDevices` bigint DEFAULT NULL,
  `ConditioningDevices_Mark` decimal(4,3) NOT NULL,
  `ElectricalAppliences_Avg_Mark` decimal(9,4) DEFAULT NULL,
  `Beds` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  `Beds_Mark` decimal(4,3) NOT NULL,
  `livingroom` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  `livingroom_Mark` decimal(4,3) NOT NULL,
  `Beds_livingroom_Avg_Mark` decimal(7,4) DEFAULT NULL,
  `Humidity` int DEFAULT NULL,
  `Humidity_Mark` decimal(4,3) NOT NULL,
  `Broken_Windows` int DEFAULT NULL,
  `Broken_Windows_Mark` decimal(4,3) NOT NULL,
  `Broken_walls` int DEFAULT NULL,
  `Broken_walls_Mark` decimal(4,3) NOT NULL,
  `Bad_Elec` int DEFAULT NULL,
  `Bad_Elec_Mark` decimal(4,3) NOT NULL,
  `Bad_Water` int DEFAULT NULL,
  `Bad_Water_Mark` decimal(4,3) NOT NULL,
  `LivingConditions_Avg_Mark` decimal(10,4) DEFAULT NULL,
  `isSelling_House_Appliances` varchar(3) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `isMain_House_Appliances` varchar(3) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `Selling_Main_House_Appliances_Mark` decimal(4,3) NOT NULL,
  `isUnwanted_House_Appliances` varchar(3) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `Selling_Unwanted_House_Appliances_Mark` decimal(4,3) NOT NULL,
  `SellingHouseAppliances_Avg_Mark` decimal(5,4) NOT NULL,
  `Num_of_Cars` bigint DEFAULT NULL,
  `Cars_Mark` decimal(5,3) NOT NULL,
  `Num_of_Houses` bigint DEFAULT NULL,
  `Houses_Mark` decimal(5,3) NOT NULL,
  `Num_of_Workplaces` bigint DEFAULT NULL,
  `Workplaces_Mark` decimal(5,3) NOT NULL,
  `Num_of_Lands` bigint DEFAULT NULL,
  `Lands_Mark` decimal(5,3) NOT NULL,
  `Num_of_Factories` bigint DEFAULT NULL,
  `Factories_Mark` decimal(5,3) NOT NULL,
  `RealAssets_Avg_Mark` decimal(28,4) DEFAULT NULL,
  `Living_Avg_Need_Mark` decimal(30,4) DEFAULT NULL,
  `Total_Income` double(17,0) DEFAULT NULL,
  `Total_Expenses` decimal(56,0) DEFAULT NULL,
  `I/E_Mark` decimal(4,3) NOT NULL,
  `Saving` varchar(14) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `Saving_Mark` decimal(5,3) NOT NULL,
  `Financial_Need_Mark` decimal(6,3) NOT NULL,
  `isSolar_Power` int DEFAULT NULL,
  `Solar_Power_Mark` decimal(4,3) NOT NULL,
  `isBattery` int DEFAULT NULL,
  `Battery_Mark` decimal(4,3) NOT NULL,
  `isAmps` int DEFAULT NULL,
  `Num_of_Amps` int NOT NULL,
  `Amps_Mark` decimal(6,3) NOT NULL,
  `isElectricity` int DEFAULT NULL,
  `Electricity_Mark` decimal(4,3) NOT NULL,
  `Energy_Avg_Need_Mark` decimal(10,4) DEFAULT NULL,
  `Num_of_Lazy` bigint DEFAULT NULL,
  `Lazy_Mark` decimal(25,3) NOT NULL,
  `ReceiverAge` int NOT NULL,
  `Husband/Wife_Age` int NOT NULL,
  `Young_Mark` decimal(5,3) NOT NULL,
  `Final_Mark` decimal(36,4) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `user` (
  `id` int NOT NULL AUTO_INCREMENT,
  `username` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  `password` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  `ProfilePicture` blob,
  `role_id` int DEFAULT NULL,
  `islogedin` int NOT NULL DEFAULT '0',
  `pc_name` varchar(50) COLLATE utf8mb4_bin NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`),
  KEY `role_id` (`role_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `version` (
  `id` int NOT NULL AUTO_INCREMENT,
  `l_version` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `l_version` (`l_version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `visitor` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(50) COLLATE utf8mb4_bin NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `visitstate` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `visittype` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(50) COLLATE utf8mb4_bin NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `work_type` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(50) COLLATE utf8mb4_bin NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `workexp` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(50) COLLATE utf8mb4_bin NOT NULL,
  `Average` float NOT NULL,
  `Needs` int NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `workfor` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  `multiplication_factor` float NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `workplace` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  `multiplication_factor` float NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `workposition` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  `name_en` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  `multiplication_factor` float NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `youngfamily_marks` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `mark` float NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

