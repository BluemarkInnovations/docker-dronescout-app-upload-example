USE `data`;
--
-- Database: `data`
--

-- --------------------------------------------------------

--
-- Table structure for table `data`
--

CREATE TABLE `data` (
	`id` INT NOT NULL AUTO_INCREMENT,
	`timestamp` DATETIME NULL DEFAULT NULL ,
	`serial_number` CHAR(21) NULL ,
	`type` CHAR(22) NULL ,
	`latitude` FLOAT NULL DEFAULT NULL,
	 `longitude` FLOAT NULL DEFAULT NULL,
	 `altitude_geodetic` FLOAT NULL DEFAULT NULL, 
	 `horizontal_speed` FLOAT NULL DEFAULT NULL, 
	 `operator_latitude` FLOAT NULL DEFAULT NULL,
	 `operator_longitude` FLOAT NULL DEFAULT NULL,
	 PRIMARY KEY (`id`)) ENGINE = InnoDB; 
