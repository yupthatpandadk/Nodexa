# Nodexa Engine build. The version comes from engine/VERSION and is reported to
# the panel as "nodexa-X.Y.Z".
VERSION  := $(shell cat VERSION)
LDFLAGS  := -s -w -X github.com/yupthatpandadk/Nodexa/engine/system.Version=nodexa-$(VERSION)
GIT_HEAD  = $(shell git rev-parse HEAD | head -c8)

build:
	GOOS=linux GOARCH=amd64 CGO_ENABLED=0 go build -trimpath -ldflags="$(LDFLAGS)" -o build/nodexa-engine_linux_amd64 -v wings.go
	GOOS=linux GOARCH=arm64 CGO_ENABLED=0 go build -trimpath -ldflags="$(LDFLAGS)" -o build/nodexa-engine_linux_arm64 -v wings.go

# Builds for the machine it runs on; used by installers/wings.sh on the node.
local:
	CGO_ENABLED=0 go build -trimpath -ldflags="$(LDFLAGS)" -o build/nodexa-engine -v wings.go

test:
	go test ./...

debug:
	go build -ldflags="-X github.com/yupthatpandadk/Nodexa/engine/system.Version=nodexa-$(GIT_HEAD)"
	sudo ./engine --debug --ignore-certificate-errors --config config.yml --pprof --pprof-block-rate 1

# Nodexa Engine only targets Linux, so lint as Linux to cover the _linux/_unix files.
lint:
	GOOS=linux golangci-lint run ./...

clean:
	rm -rf build/

.PHONY: build local test debug lint clean
