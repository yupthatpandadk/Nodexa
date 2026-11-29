<?php

namespace Pterodactyl\Tests\Nodexa;

use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;
use Pterodactyl\Http\Middleware\TrimStrings;
use Pterodactyl\Http\Middleware\PreserveDatabaseEmptyStrings;

final class DatabaseBrowserInputTest extends TestCase
{
    private function normalized(string $path, array $input): array
    {
        $request = Request::create($path, 'PUT', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($input));

        return (new TrimStrings())->handle($request, fn ($r) =>
            (new PreserveDatabaseEmptyStrings())->handle($r, fn ($r) => $r->all())
        );
    }

    public function test_database_keys_and_values_are_preserved_exactly(): void
    {
        $input = [
            'keys' => ['id' => '  key  ', 'part' => ''],
            'values' => ['label' => '  value  ', 'blank' => '', 'null' => null, 'zero' => '0'],
        ];
        self::assertSame($input, $this->normalized('/api/client/servers/server-id/databases/db-id/browser/tables/example/rows', $input));
    }

    public function test_ordinary_form_input_still_uses_laravel_normalization(): void
    {
        self::assertSame(['name' => 'example', 'description' => null], $this->normalized('/admin/users/view/1', [
            'name' => ' example ', 'description' => '',
        ]));
    }
}
