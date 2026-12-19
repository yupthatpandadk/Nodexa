package router

import (
	"os"
	"path/filepath"
	"strconv"
	"strings"
	"testing"
)

func TestTailLines(t *testing.T) {
	p := filepath.Join(t.TempDir(), "log")
	var b strings.Builder
	for i := 1; i <= 50; i++ {
		b.WriteString("line " + strconv.Itoa(i) + "\n")
	}
	if err := os.WriteFile(p, []byte(b.String()), 0o600); err != nil {
		t.Fatal(err)
	}
	got := tailLines(p, 40)
	if len(got) != 40 || got[0] != "line 11" || got[39] != "line 50" {
		t.Fatalf("got %d lines: %q ... %q", len(got), got[0], got[len(got)-1])
	}
	if got := tailLines(filepath.Join(t.TempDir(), "missing"), 40); len(got) != 0 {
		t.Fatalf("missing file: %v", got)
	}
}
