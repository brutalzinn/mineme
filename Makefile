# MineMe development tasks. Web app lives in web/, mods in minecraft/.
# Production deploy is in web/Makefile (`make deploy` here forwards to it).

WEB        := web
MC         := minecraft
JDK21      ?= $(HOME)/.local/jdks/jdk-21.0.13.1+2
MC_MODS    ?= /mnt/c/Users/rober/AppData/Roaming/.minecraft/mods
# Projects and the Java each needs come from minecraft/targets.json.
TARGETS        := $(shell php -r 'foreach (json_decode(file_get_contents("$(MC)/targets.json")) as $$t) echo $$t->project, " ";')
JDK21_PROJECTS := $(shell php -r 'foreach (json_decode(file_get_contents("$(MC)/targets.json")) as $$t) if ($$t->java >= 21) echo $$t->project, " ";')

.PHONY: help setup dev serve queue test pint dusk demo demo-update demo-remove \
        mod mod-test mod-check mods jars install-mod docker-up docker-down deploy clean-mods

help:
	@echo "Web:       setup dev serve queue test pint dusk"
	@echo "Demo pack: demo demo-update demo-remove"
	@echo "Mods:      mod (Forge 1.20.1)  mod-test  mod-check  mods (all targets)  install-mod"
	@echo "           jars: build every target into output/ (release asset names)"
	@echo "           build one: make mod-<project>   e.g. make mod-fabric-1.21"
	@echo "Docker:    docker-up docker-down"
	@echo "Prod:      deploy (see web/Makefile for more)"

## ---------- web ----------
setup:
	cd $(WEB) && composer setup

dev:
	cd $(WEB) && composer dev

serve:
	cd $(WEB) && php artisan serve --host=0.0.0.0 --port=8000

queue:
	cd $(WEB) && php artisan queue:work --tries=3

test:
	cd $(WEB) && ./vendor/bin/pest

pint:
	cd $(WEB) && ./vendor/bin/pint

dusk:
	cd $(WEB) && php artisan dusk

demo:
	cd $(WEB) && php artisan app:seed-demo-modpack

demo-update demo-remove:
	cd $(WEB) && php artisan app:create-demo-commit $(@:demo-%=%)

## ---------- minecraft ----------
mod: mod-forge-mod

mod-test:
	cd $(MC)/forge-mod && ./gradlew test

mod-check:
	cd $(MC)/forge-mod && ./gradlew check

mod-%:
	cd $(MC)/$* && $(if $(filter $*,$(JDK21_PROJECTS)),JAVA_HOME=$(JDK21)) ./gradlew build

mods: $(addprefix mod-,$(TARGETS))

# Build every target and collect the jars in output/ under their release asset
# names (e.g. output/mineme-forge-1.20.1.jar). Skips -dev/-sources jars.
OUTPUT := output
jars: mods
	rm -rf $(OUTPUT) && mkdir -p $(OUTPUT)
	@php -r 'foreach (json_decode(file_get_contents("$(MC)/targets.json")) as $$t) echo $$t->project, " ", $$t->asset, "\n";' | \
	while read project asset; do \
		jar=$$(ls $(MC)/$$project/build/libs/*.jar | grep -Ev -- '-(dev|sources|all)\.jar$$' | head -1); \
		cp "$$jar" "$(OUTPUT)/$$asset" && echo "$(OUTPUT)/$$asset <- $$jar"; \
	done

install-mod: mod
	cp $(MC)/forge-mod/build/libs/mineme-0.1.0.jar $(MC_MODS)/

## ---------- docker / prod ----------
docker-up:
	cd $(WEB) && docker compose up -d --build

docker-down:
	cd $(WEB) && docker compose down

deploy:
	$(MAKE) -C $(WEB) deploy
