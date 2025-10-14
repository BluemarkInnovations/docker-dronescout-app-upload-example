FROM php:8.2-fpm-alpine


#RUN docker-php-ext-install mysqli 
#RUN docker-php-ext-enable mysqli 
RUN docker-php-ext-install pdo_mysql 
RUN docker-php-ext-enable pdo_mysql 

#
#RUN docker-php-ext-install pdo_mysql
# Copy the php config file

COPY ./docker/php/php-fpm.conf /usr/local/etc/php-fpm.d/www.conf

#install mysql extension
#RUN docker-php-ext-configure gd --with-png-dir=/usr --with-jpeg-dir=/usr 
#RUN docker-php-ext-install gd mbstring pdo pdo_mysql pdo_pgsql
#RUN docker-php-ext-enable mysqli pdo_mysql

# Copy the application code
COPY . /app

VOLUME ["/app"]
