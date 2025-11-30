DC=docker compose -f docker/compose.yml

up:
	$(DC) up -d

down:
	$(DC) down

logs:
	$(DC) logs -f

migrate:
	$(DC) exec api php artisan migrate

seed:
	$(DC) exec api php artisan db:seed

bash-api:
	$(DC) exec api bash

composer:
	$(DC) exec api composer install

artisan:
	$(DC) exec api php artisan $(cmd)

pnpm:
	$(DC) exec next sh -lc "corepack enable && pnpm $(cmd)"
