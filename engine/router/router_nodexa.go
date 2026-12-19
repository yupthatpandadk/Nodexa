package router

import (
	"bytes"
	"context"
	"net/http"
	"os"
	"os/exec"
	"strings"
	"time"

	"github.com/gin-gonic/gin"

	"github.com/yupthatpandadk/Nodexa/engine/system"
)

// The Nodexa installer (installers/wings.sh) puts the update helper on the node.
// It downloads and runs the installer in update mode, which rebuilds Engine and
// restarts this service.
const (
	engineUpdateUnit   = "nodexa-engine-update"
	engineUpdateHelper = "/usr/local/sbin/nodexa-engine-update"
	engineUpdateLog    = "/var/log/nodexa-engine-update.log"
	engineUpdateLines  = 40
)

func engineUpdateSupported() bool {
	_, err := os.Stat(engineUpdateHelper)
	return err == nil
}

func engineUpdateRunning(ctx context.Context) bool {
	return exec.CommandContext(ctx, "systemctl", "is-active", "--quiet", engineUpdateUnit).Run() == nil
}

// tailLines returns the last n lines of a file, or none if it can't be read.
func tailLines(path string, n int) []string {
	b, err := os.ReadFile(path) //nolint:gosec // fixed path
	if err != nil {
		return []string{}
	}
	lines := strings.Split(strings.TrimRight(string(b), "\n"), "\n")
	if len(lines) > n {
		lines = lines[len(lines)-n:]
	}
	return lines
}

// Returns whether this node can update itself, whether an update is running and
// the end of the last update's log.
func getEngineUpdate(c *gin.Context) {
	ctx, cancel := context.WithTimeout(c.Request.Context(), 10*time.Second)
	defer cancel()

	c.JSON(http.StatusOK, gin.H{
		"supported": engineUpdateSupported(),
		"running":   engineUpdateRunning(ctx),
		"version":   system.Version,
		"log":       tailLines(engineUpdateLog, engineUpdateLines),
	})
}

// Starts the update in its own systemd unit, so it keeps running when the
// update restarts this process.
func postEngineUpdate(c *gin.Context) {
	if !engineUpdateSupported() {
		c.AbortWithStatusJSON(http.StatusNotImplemented, gin.H{
			"error": "This node was not installed with the Nodexa installer, so it cannot update itself.",
		})
		return
	}

	ctx, cancel := context.WithTimeout(c.Request.Context(), 10*time.Second)
	defer cancel()
	if engineUpdateRunning(ctx) {
		c.AbortWithStatusJSON(http.StatusConflict, gin.H{"error": "An update is already running on this node."})
		return
	}

	var stderr bytes.Buffer
	cmd := exec.CommandContext(ctx, "systemd-run", "--unit="+engineUpdateUnit, "--collect", "--no-block", "--quiet", engineUpdateHelper)
	cmd.Stderr = &stderr
	if err := cmd.Run(); err != nil {
		msg := strings.TrimSpace(stderr.String())
		if msg == "" {
			msg = err.Error()
		}
		c.AbortWithStatusJSON(http.StatusInternalServerError, gin.H{"error": "Could not start the update: " + msg})
		return
	}

	c.JSON(http.StatusAccepted, gin.H{"started": true, "version": system.Version})
}
