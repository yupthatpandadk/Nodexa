# Stage 1 (Build)
FROM golang:1.27.2-alpine AS builder

ARG VERSION
RUN apk add --update --no-cache git make mailcap
WORKDIR /app/
COPY go.mod go.sum /app/
RUN go mod download
COPY . /app/
RUN VERSION="${VERSION:-nodexa-$(cat VERSION)}" && CGO_ENABLED=0 go build \
    -ldflags="-s -w -X github.com/yupthatpandadk/Nodexa/engine/system.Version=$VERSION" \
    -v \
    -trimpath \
    -o nodexa-engine \
    wings.go
RUN echo "ID=\"distroless\"" > /etc/os-release

# Stage 2 (Final)
FROM gcr.io/distroless/static:latest
COPY --from=builder /etc/os-release /etc/os-release
COPY --from=builder /etc/mime.types /etc/mime.types

COPY --from=builder /app/nodexa-engine /usr/bin/

ENTRYPOINT ["/usr/bin/nodexa-engine"]
CMD ["--config", "/etc/nodexa/config.yml"]

EXPOSE 8080 2022
