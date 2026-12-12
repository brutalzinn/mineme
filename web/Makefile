# MineMe — deploy to the Contabo VPS with rsync over SSH.
#
# Same layout as the other sites on the box (Apache + PHP 8.4 FPM):
#   /var/www/html/$(DOMAIN)/prod                 app root (public/ is the DocumentRoot)
#   /etc/apache2/sites-available/$(DOMAIN).conf  vhost
#   /etc/php/8.4/fpm/pool.d/mineme.conf          own FPM pool (large upload limits)
#   mineme-queue.service                         queue worker
#   MySQL database $(DB_NAME), using the same account as bar.robertinho.net
#
# First time:  make setup  ->  make deploy  ->  (DNS ok) make ssl
# Afterwards:  make deploy

SSH_HOST   ?= contabo
DOMAIN     ?= mineme.robertinho.net
REMOTE_DIR ?= /var/www/html/$(DOMAIN)/prod
WEB_USER   ?= www-data
SERVICE    ?= mineme-queue
FPM_SOCK   ?= /run/php/php8.4-fpm-mineme.sock
DB_NAME    ?= robertinho_mineme
# Existing site whose MySQL account MineMe reuses.
DB_ENV_FROM ?= /var/www/html/bar.robertinho.net/prod/.env

SSH     := ssh $(SSH_HOST)
REMOTE  := cd $(REMOTE_DIR) &&
ARTISAN := sudo -u $(WEB_USER) php artisan

RSYNC_EXCLUDES := \
	--exclude=.git/ \
	--exclude=/.env \
	--exclude=/.env.docker \
	--exclude=/.env.dusk.local \
	--exclude=/.env.backup \
	--exclude=/.env.production \
	--exclude=/node_modules/ \
	--exclude=/vendor/ \
	--exclude=/storage/ \
	--exclude=/public/storage \
	--exclude=/public/hot \
	--exclude=/tests/ \
	--exclude=/docker/ \
	--exclude=.idea/ \
	--exclude=.playwright-mcp/ \
	--exclude=.phpunit.cache/

.PHONY: help setup db fpm vhost worker ssl build sync deploy env migrate logs worker-logs restart-worker ssh

help:
	@echo "make setup           First-time setup: code, .env, FPM pool, vhost, queue worker"
	@echo "make deploy          Build assets, rsync, composer install, migrate, cache, restart worker"
	@echo "make ssl             Let's Encrypt cert + http->https redirect (DNS must point at the VPS)"
	@echo "make env             Edit the server .env"
	@echo "make migrate         Run migrations"
	@echo "make logs            Tail laravel.log"
	@echo "make worker-logs     Tail queue worker journal"
	@echo "make restart-worker  Restart the queue worker"
	@echo "make ssh             Shell in the app dir"
	@echo "Vars: SSH_HOST=$(SSH_HOST) DOMAIN=$(DOMAIN)"

## ---------- first-time setup ----------

setup: build sync fpm vhost worker db
	$(SSH) '$(REMOTE) \
		mkdir -p storage/app/public storage/app/private storage/app/mineme-staging \
		         storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache && \
		if [ ! -f .env ]; then \
			U=$$(grep ^DB_USERNAME= $(DB_ENV_FROM) | cut -d= -f2) && P=$$(grep ^DB_PASSWORD= $(DB_ENV_FROM) | cut -d= -f2-) && \
			sed -e "s|^APP_NAME=.*|APP_NAME=MineMe|" \
			    -e "s|^APP_ENV=.*|APP_ENV=production|" \
			    -e "s|^APP_DEBUG=.*|APP_DEBUG=false|" \
			    -e "s|^APP_URL=.*|APP_URL=https://$(DOMAIN)|" \
			    -e "s|^FORCE_HTTPS=.*|FORCE_HTTPS=true|" \
			    -e "s|^DB_CONNECTION=.*|DB_CONNECTION=mysql\nDB_HOST=127.0.0.1\nDB_PORT=3306\nDB_DATABASE=$(DB_NAME)\nDB_USERNAME=$$U\nDB_PASSWORD=$$P|" \
			    -e "/^# *DB_/d" .env.example > .env; \
		fi && \
		chown -R $(WEB_USER):$(WEB_USER) $(REMOTE_DIR) && \
		sudo -u $(WEB_USER) composer install --no-dev --optimize-autoloader --no-interaction && \
		(grep -q "^APP_KEY=base64" .env || $(ARTISAN) key:generate --force)'
	@echo "Setup done. Now run 'make deploy'."

# New database on the shared MySQL, granted to the account the other sites use.
db:
	$(SSH) 'U=$$(grep ^DB_USERNAME= $(DB_ENV_FROM) | cut -d= -f2) && \
		mysql -e "CREATE DATABASE IF NOT EXISTS $(DB_NAME) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; \
		          GRANT ALL PRIVILEGES ON $(DB_NAME).* TO \`$$U\`@\`localhost\`;"'

# Dedicated pool so MineMe gets large upload limits without touching other sites.
fpm:
	$(SSH) 'printf "%s\n" \
		"[mineme]" \
		"user = $(WEB_USER)" \
		"group = $(WEB_USER)" \
		"listen = $(FPM_SOCK)" \
		"listen.owner = www-data" \
		"listen.group = www-data" \
		"pm = ondemand" \
		"pm.max_children = 10" \
		"pm.process_idle_timeout = 30s" \
		"php_admin_value[upload_max_filesize] = 300M" \
		"php_admin_value[post_max_size] = 300M" \
		"php_admin_value[memory_limit] = 512M" \
		"php_admin_value[max_execution_time] = 120" \
		"php_admin_value[max_input_time] = 120" \
		"php_admin_value[max_file_uploads] = 2000" \
		> /etc/php/8.4/fpm/pool.d/mineme.conf && php-fpm8.4 -t && systemctl reload php8.4-fpm'

vhost:
	$(SSH) 'printf "%s\n" \
		"<VirtualHost *:80>" \
		"    ServerName $(DOMAIN)" \
		"    DocumentRoot $(REMOTE_DIR)/public" \
		"    <Directory $(REMOTE_DIR)/public>" \
		"        AllowOverride All" \
		"        Require all granted" \
		"    </Directory>" \
		"    <FilesMatch \\.php\$$>" \
		"        SetHandler \"proxy:unix:$(FPM_SOCK)|fcgi://mineme\"" \
		"    </FilesMatch>" \
		"    LimitRequestBody 0" \
		"    ErrorLog \$${APACHE_LOG_DIR}/$(DOMAIN)-error.log" \
		"    CustomLog \$${APACHE_LOG_DIR}/$(DOMAIN)-access.log combined" \
		"</VirtualHost>" > /etc/apache2/sites-available/$(DOMAIN).conf && \
		a2ensite $(DOMAIN).conf >/dev/null && apache2ctl configtest && systemctl reload apache2'

worker:
	$(SSH) 'printf "%s\n" \
		"[Unit]" \
		"Description=MineMe queue worker" \
		"After=network.target mysql.service" \
		"Wants=mysql.service" \
		"StartLimitIntervalSec=0" \
		"[Service]" \
		"User=$(WEB_USER)" \
		"Restart=always" \
		"RestartSec=5" \
		"WorkingDirectory=$(REMOTE_DIR)" \
		"ExecStart=/usr/bin/php artisan queue:work database --sleep=3 --tries=3 --timeout=120 --max-time=3600" \
		"[Install]" \
		"WantedBy=multi-user.target" > /etc/systemd/system/$(SERVICE).service && \
		systemctl daemon-reload && systemctl enable $(SERVICE) >/dev/null'

# certbot --redirect adds the http -> https 301; FORCE_HTTPS=true in .env makes Laravel generate https URLs.
# Runs on every deploy. Issues the cert once DNS resolves (certbot.timer only renews
# existing certs, it never issues new ones); skips quietly until then.
ssl:
	@$(SSH) 'if [ -d /etc/letsencrypt/live/$(DOMAIN) ]; then echo "SSL: certificate present (auto-renewed by certbot.timer)"; \
		elif getent hosts $(DOMAIN) >/dev/null; then \
			certbot --apache -d $(DOMAIN) --redirect --non-interactive --agree-tos --register-unsafely-without-email; \
		else echo "SSL: skipped, $(DOMAIN) does not resolve yet (add the DNS A record, then make deploy or make ssl)"; fi'

## ---------- deploy ----------

build:
	npm run build

sync:
	$(SSH) 'mkdir -p $(REMOTE_DIR)'
	rsync -az --delete $(RSYNC_EXCLUDES) ./ $(SSH_HOST):$(REMOTE_DIR)/

deploy: build sync worker
	$(SSH) '$(REMOTE) \
		chown -R $(WEB_USER):$(WEB_USER) $(REMOTE_DIR) && \
		sudo -u $(WEB_USER) composer install --no-dev --optimize-autoloader --no-interaction && \
		$(ARTISAN) migrate --force && \
		$(ARTISAN) storage:link --force && \
		$(ARTISAN) optimize && \
		systemctl restart $(SERVICE)'
	@$(MAKE) --no-print-directory ssl
	@echo "Deployed -> https://$(DOMAIN)"

## ---------- utilities ----------

env:
	$(SSH) -t 'nano $(REMOTE_DIR)/.env'

migrate:
	$(SSH) '$(REMOTE) $(ARTISAN) migrate --force'

logs:
	$(SSH) 'tail -n 100 -f $(REMOTE_DIR)/storage/logs/laravel.log'

worker-logs:
	$(SSH) 'journalctl -u $(SERVICE) -n 100 -f'

restart-worker:
	$(SSH) 'systemctl restart $(SERVICE)'

ssh:
	$(SSH) -t 'cd $(REMOTE_DIR) && exec bash'
