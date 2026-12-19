.PHONY: frontend-install frontend-test frontend-build
.PHONY: sidecar-e2e sidecar-browsers sidecar-test sidecar-stub up infra down logs build ps topics models cluster-id key e2e health scan composer-install migrate test test-db test-all lint

up:
	docker compose up -d --build
infra:
	docker compose up -d postgres redis kafka kafka-ui ollama && docker compose run --rm kafka-init
down:
	docker compose down
logs:
	docker compose logs -f --tail=100
build:
	docker compose build
ps:
	docker compose ps
topics:
	docker compose run --rm kafka-init
models:
	docker compose exec ollama ollama pull qwen2.5:14b-instruct-q4_K_M && docker compose exec ollama ollama pull qwen2.5:7b-instruct-q4_K_M
cluster-id:
	docker run --rm apache/kafka:3.9.0 /opt/kafka/bin/kafka-storage.sh random-uuid
key:
	docker run --rm php:8.4-cli php -r 'echo base64_encode(sodium_crypto_secretbox_keygen()), PHP_EOL;'
sidecar-e2e:
	docker compose --profile e2e up -d hh-stub
	docker run --rm --network resonance_default --entrypoint sh -e HH_BASE_URL=http://hh-stub -v "$(PWD)/playwright-sidecar/src:/app/src:ro" -v "$(PWD)/playwright-sidecar/tsconfig.json:/app/tsconfig.json:ro" -v "$(PWD)/playwright-sidecar/tsconfig:/app/tsconfig:ro" -v resonance_playwright-browsers:/root/.cache/ms-playwright resonance-playwright -c 'cd /app && npx tsc -p tsconfig.json && mkdir -p dist/hh && cp src/hh/*.json dist/hh/ && node --test dist/tests/browser.e2e.js'
sidecar-browsers:
	docker compose exec playwright npx playwright install chromium
sidecar-test:
	docker run --rm --entrypoint sh -v "$(PWD)/playwright-sidecar/src:/app/src:ro" -v "$(PWD)/playwright-sidecar/tsconfig.json:/app/tsconfig.json:ro" -v "$(PWD)/playwright-sidecar/tsconfig:/app/tsconfig:ro" -v "$(PWD)/docs:/docs:ro" -e SCHEMAS_DIR=/docs/schemas/sidecar resonance-playwright -c 'cd /app && npx tsc -p tsconfig.json && mkdir -p dist/hh && cp src/hh/*.json dist/hh/ && node --test dist/tests/*.test.js'
sidecar-stub:
	docker compose --profile e2e up -d playwright-stub
e2e:
	docker compose --profile e2e up -d hh-stub
health:
	curl -fsS http://localhost:8080/api/v1/health && curl -fsS http://localhost:3001/health && docker compose exec redis redis-cli ping && docker compose exec postgres pg_isready -U rezonans
scan:
	docker run --rm -v "$(PWD):/src" aquasec/trivy:0.58.0 fs --severity HIGH,CRITICAL --exit-code 1 /src
composer-install:
	docker run --rm -v "$(PWD)/backend:/app" -w /app composer:2 install --ignore-platform-reqs --no-interaction
migrate:
	docker compose exec php php bin/console doctrine:migrations:migrate -n
test:
	docker compose exec php vendor/bin/phpunit --testsuite Unit
test-db:
	docker compose exec php php bin/console doctrine:database:create --if-not-exists --env=test
	docker compose exec php php bin/console doctrine:migrations:migrate -n --env=test
test-all: test-db
	docker compose exec php vendor/bin/phpunit
lint:
	docker compose exec php vendor/bin/phpstan analyse -c phpstan.neon
	docker compose exec php php -d memory_limit=450M vendor/bin/psalm --no-cache --no-progress --threads=1
kafka-reset:
	docker compose down && docker volume rm resonance_kafkadata && docker compose up -d kafka && docker compose run --rm kafka-init
composer-update:
	docker run --rm -v "$(PWD)/backend:/app" -w /app composer:2 update symfony/var-exporter --ignore-platform-reqs --no-interaction
FRONTEND_RUN = docker run --rm --user root --entrypoint sh -v $(CURDIR)/frontend:/app -v resonance_frontend_node_modules:/app/node_modules -w /app resonance-playwright:latest -c

frontend-install:
	$(FRONTEND_RUN) "npm install --no-audit --no-fund"
frontend-test:
	$(FRONTEND_RUN) "npx tsc --noEmit && npx vitest run"
frontend-build:
	$(FRONTEND_RUN) "npm run build"
