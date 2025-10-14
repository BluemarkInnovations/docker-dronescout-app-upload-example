# Docker DroneScout Bridge data upload example

[![Software License][ico-license]](LICENSE)

## What is it?

A basic example to push data from [DroneScout pro app](https://dronescout.co/app/) to a docker stack which puts the received data in a mySQL database. It is based on PHP-FPM, NGINX, mySQL and phpMyAdmin. (You need to have a Platinum subscription for DroneScout pro app in order to unlock this feature.)

### Prerequisites

[Install docker on your machine.][install-docker]

## Installation

Clone this repository.

``` bash
$ git clone https://github.com/BluemarkInnovations/docker-dronescout-app-upload-example
```

Switch to the cloned directory.

``` bash
$ cd docker-dronescout-app-upload-example
```

## Configuration

Set the username/password and the credentials for the mySQL database. Change these lines in docker-compose.yml to your own. 

<code>
	MYSQL_ROOT_PASSWORD: 'lJSCy8PrxHOPBeoA'         
    MYSQL_USER: 'dronescout'    
    MYSQL_PASSWORD: 'KsvrcCVqQVwRRWKD'    
</code>

b) Also edit the file public/index.php. Here you can define the username/password that the user needs to enter in the DroneScout pro app. Make sure the mySQL credentials match the one set in docker-compose.yml

<code>
//config section  
$username = 'bluemark';  
$password = 'dronescout';  
$msql_username = 'dronescout';  
$msql_password = 'KsvrcCVqQVwRRWKD'; # mysql username/password should be same to the one set in docker-compose.yml  
$log_to_file = '0'; //log to data.log if set to 1. Make sure data.log has write access for the webserver user! I.e. chmod 777 data.log  
</code>

c) In docker-compose.yml the web container has two options for external access. In option a) the server can be accessed using a specific port. In the example it is port 8080. If you use a [nginx-proxy-server](https://hub.docker.com/r/jwilder/nginx-proxy/), you can use a virtual domain. This option has been described in option b).



## Deploy the Docker stack

``` bash
$ docker compose up -d
```

## Test and go live 
You can enter the server address and credentials in your DroneScout pro app in the Push to External Server section (in Preferences). You need to have a Platinum subscription in order to unlock this feature. Press **Test Server** to verify that the app can access the server.

Data will automatically be inserted in the table **data**. It can be viewed using the myadmin container. Default this can be accessed at port 8081.



## License

The MIT License (MIT). Please see [License File](LICENSE) for more information.

[ico-license]: https://img.shields.io/badge/license-MIT-brightgreen.svg?style=flat-square
[install-docker]: https://docs.docker.com/engine/installation
