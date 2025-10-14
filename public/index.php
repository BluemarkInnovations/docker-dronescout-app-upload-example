<?php

//config section
$username = 'bluemark'; #credentials for DroneScout pro app
$password = 'dronescout';
$msql_username = 'dronescout'; # mysql username/password should be same to the one set in docker-compose.yml
$msql_password = 'KsvrcCVqQVwRRWKD'; 
$log_to_file = '0'; //log to data.log if set to 1. Make sure data.log has write access for the webserver user! I.e. chmod 777 data.log



if (!isset($_SERVER['PHP_AUTH_USER'])) {
    http_response_code(403); exit;
    exit;
} else
{
	if ($_SERVER['PHP_AUTH_USER'] == $username)
	{
		if ($_SERVER['PHP_AUTH_PW'] == $password)
		{
			$payload = (gzdecode(file_get_contents('php://input')));
			if ( $log_to_file == '1')
			{
				$file = 'data.log';
				file_put_contents($file, $payload, FILE_APPEND | LOCK_EX);
				file_put_contents($file, "\n", FILE_APPEND | LOCK_EX);
			}
			
			$data =json_decode($payload);
			if ( strlen($data->{'serialNumber'}) > 0)
			{
				 // credentials
				$dsn = 'mysql:host=db;dbname=data;port=3306;charset=utf8mb4';

				// save to database
				$pdo = new PDO($dsn, $msql_username, $msql_password);
				$statement = $pdo->prepare('INSERT INTO data (id, timestamp, serial_number, type, latitude, longitude, altitude_geodetic, horizontal_speed, operator_latitude, operator_longitude)
					VALUES (?,?,?,?,?,?,?,?,?,?)');
				$statement->execute(array(NULL,$data->{'lastUpdate'},$data->{'serialNumber'},$data->{'uaType'},$data->{'locationMessage'}->{'lat'},$data->{'locationMessage'}->{'lon'},$data->{'locationMessage'}->{'altitudeGeodetic'},$data->{'locationMessage'}->{'horizontalSpeed'},$data->{'systemDataMessage'}->{'operatorLocation'}->{'lat'},$data->{'systemDataMessage'}->{'operatorLocation'}->{'lon'}));
			}
			http_response_code(200);
			exit;
		}
		else
		{
			http_response_code(403); exit;
		}
	} else
	{
		http_response_code(403); exit;
	}

}

?>


