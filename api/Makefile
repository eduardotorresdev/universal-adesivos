php = "/opt/cpanel/ea-php82/root/usr/bin/php"

post-deploy:
	$(php) artisan config:clear
	$(php) artisan migrate --force
	$(php) artisan permissions:generate
	$(php) artisan db:seed --class=FiltroSeeder --force
