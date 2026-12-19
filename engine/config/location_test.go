package config

import (
	"os"
	"path/filepath"
	"testing"
)

// A node moved from Wings keeps using /etc/pterodactyl/config.yml until
// /etc/nodexa/config.yml exists; an explicit --config is always respected.
func TestResolveLocation(t *testing.T) {
	dir := t.TempDir()
	def := filepath.Join(dir, "nodexa", "config.yml")
	legacy := filepath.Join(dir, "pterodactyl", "config.yml")
	custom := filepath.Join(dir, "custom.yml")

	if got := resolveLocation(def, def, legacy); got != def {
		t.Fatalf("no files: got %s, want %s", got, def)
	}

	if err := os.MkdirAll(filepath.Dir(legacy), 0o755); err != nil {
		t.Fatal(err)
	}
	if err := os.WriteFile(legacy, []byte("debug: false\n"), 0o600); err != nil {
		t.Fatal(err)
	}
	if got := resolveLocation(def, def, legacy); got != legacy {
		t.Fatalf("only Wings config: got %s, want %s", got, legacy)
	}
	if got := resolveLocation(custom, def, legacy); got != custom {
		t.Fatalf("explicit path: got %s, want %s", got, custom)
	}

	if err := os.MkdirAll(filepath.Dir(def), 0o755); err != nil {
		t.Fatal(err)
	}
	if err := os.WriteFile(def, []byte("debug: false\n"), 0o600); err != nil {
		t.Fatal(err)
	}
	if got := resolveLocation(def, def, legacy); got != def {
		t.Fatalf("both files: got %s, want %s", got, def)
	}
}
