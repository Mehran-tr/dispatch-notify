# Optional .env.docker overrides image names (registry mirror); see .env.docker.dist.
-include .env.docker
export

NODE_IMAGE ?= node:22-alpine
DC      = docker compose
PHP     = $(DC) exec php
CONSOLE = $(PHP) php bin/console

.DEFAULT_GOAL := help

help: ## Show this help
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-16s\033[0m %s\n", $$1, $$2}'

## —— Stack ————————————————————————————————————————
up: ## Build and start the stack (API :8080, demo client :5173)
	$(DC) up -d --build
	$(DC) up -d --wait php database rabbitmq redis client

down: ## Stop the stack
	$(DC) down --remove-orphans

logs: ## Follow logs
	$(DC) logs -f

logs-workers: ## Follow worker logs (fan-out + deliveries)
	$(DC) logs -f worker-outbox worker-deliveries

scale: ## Scale delivery workers: make scale n=4
	$(DC) up -d --no-recreate --scale worker-deliveries=$(n)

sh: ## Shell into the PHP container
	$(PHP) sh

## —— App ——————————————————————————————————————————
install: ## Install PHP dependencies
	$(PHP) composer install

migrate: ## Run database migrations
	$(CONSOLE) doctrine:migrations:migrate --no-interaction

client-app: ## Create a client app: make client-app name=acme [args=--require-signing]
	$(CONSOLE) app:client-app:create $(name) $(args)

fcm: ## Attach a Firebase service account: make fcm app=<client-app-id> key=var/fcm-key.json (path inside the project)
	$(CONSOLE) app:client-app:configure-fcm $(app) $(key)

failed: ## Dead-letter queue: messages whose handler kept failing
	$(CONSOLE) messenger:failed:show

failed-retry: ## Re-process the dead-letter queue (after fixing the cause)
	$(CONSOLE) messenger:failed:retry --force

recover: ## Recover stuck deliveries now (also runs every minute)
	$(CONSOLE) app:deliveries:recover

partitions: ## Show delivery-log partition changes without applying them
	$(CONSOLE) app:deliveries:partitions --dry-run

## —— Observability & load test ———————————————————
observability: ## Start Prometheus (:9090) and Grafana (:3000, dashboard "Dispatch Notify")
	$(DC) --profile observability up -d

loadtest-seed: ## Seed 1M users / 1.5M devices: make loadtest-seed app=<client-app-id> [users=1000000]
	$(CONSOLE) app:load-test:seed --client-app=$(app) --users=$(or $(users),1000000) --reset

loadtest: ## Run k6: make loadtest key=<api-key> [rate=200] [duration=5m]
	LOADTEST_API_KEY=$(key) LOADTEST_RATE=$(or $(rate),200) LOADTEST_DURATION=$(or $(duration),5m) $(DC) --profile loadtest run --rm k6

encryption-key: ## Generate an APP_ENCRYPTION_KEY (32 random bytes, base64)
	@php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'

vapid: ## Generate a VAPID key pair for Web Push
	docker run --rm $(NODE_IMAGE) npx --yes web-push generate-vapid-keys

## —— Quality ——————————————————————————————————————
test-db: ## Create and migrate the test database
	$(CONSOLE) doctrine:database:create --env=test --if-not-exists
	$(CONSOLE) doctrine:migrations:migrate --env=test --no-interaction

test: ## Run all tests
	$(PHP) composer test

stan: ## Static analysis (PHPStan, level max)
	$(CONSOLE) cache:warmup --env=dev
	$(PHP) composer stan

deptrac: ## Architecture rules (layers + modules)
	$(PHP) composer deptrac

cs: ## Check coding style
	$(PHP) composer cs

cs-fix: ## Fix coding style
	$(PHP) composer cs:fix

qa: cs stan deptrac test ## Everything CI runs

hooks: ## Run `make qa` automatically before every git push
	git config core.hooksPath .githooks
	@echo "pre-push hook enabled (.githooks/pre-push)"

.PHONY: observability loadtest-seed loadtest hooks fcm
.PHONY: help up down logs logs-workers scale sh install migrate client-app failed failed-retry recover partitions encryption-key vapid test-db test stan deptrac cs cs-fix qa
