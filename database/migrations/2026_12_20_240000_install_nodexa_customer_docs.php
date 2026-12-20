<?php

use Illuminate\Database\Migrations\Migration;
use Pterodactyl\Services\Nodexa\DocsLibrary;

return new class extends Migration {
    public function up(): void
    {
        // Adds the built-in customer documentation to the Vidensbase.
        // Existing categories and articles with the same slug are kept as they are.
        DocsLibrary::installCustomerDocs();
    }

    public function down(): void
    {
        // Articles may have been edited by admins, so they are left in place.
    }
};
