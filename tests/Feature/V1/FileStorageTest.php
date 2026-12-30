<?php

namespace Tests\Feature\V1;

use App\Services\v1\BillingStorageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FileStorageTest extends TestCase
{
    private const TOKEN = 'token-de-prueba';

    private const DISKS = ['public' => 'public', 'private' => 'local'];

    protected function setUp(): void
    {
        parent::setUp();

        config(['storage.api_key' => self::TOKEN, 'storage.max_file_size' => 100]);

        // Todos los discos son falsos: las pruebas nunca tocan archivos reales.
        foreach (['public', 'local', 'billing'] as $disk) {
            Storage::fake($disk);
        }
    }

    public static function visibilities(): array
    {
        return ['public' => ['public'], 'private' => ['private']];
    }

    #[DataProvider('visibilities')]
    public function test_upload_without_name_keeps_using_a_uuid(string $visibility): void
    {
        $path = $this->upload($visibility, ['directory' => 'clientes/fotos'])->assertCreated()->json('data.path');

        $this->assertMatchesRegularExpression('#\Aclientes/fotos/[0-9a-f-]{36}\.jpg\z#', $path);
        Storage::disk(self::DISKS[$visibility])->assertExists($path);
    }

    #[DataProvider('visibilities')]
    public function test_upload_with_name_does_not_overwrite_unless_asked(string $visibility): void
    {
        $disk = Storage::disk(self::DISKS[$visibility]);
        $data = ['directory' => 'carpinteria/docs', 'name' => 'a.txt'];

        $this->upload($visibility, $data, 'uno')->assertCreated()->assertJsonPath('data.path', 'carpinteria/docs/a.txt');
        $this->upload($visibility, $data, 'dos')->assertConflict();
        $this->assertSame('uno', $disk->get('carpinteria/docs/a.txt'));

        $this->upload($visibility, $data + ['overwrite' => '1'], 'dos')->assertCreated();
        $this->assertSame('dos', $disk->get('carpinteria/docs/a.txt'));
    }

    public function test_only_private_accepts_executable_types(): void
    {
        $data = ['directory' => 'carpinteria/docs', 'name' => 'script.PHP'];

        $this->upload('private', $data)->assertCreated();
        $this->upload('public', $data)->assertUnprocessable();
        $this->upload('public', ['directory' => 'carpinteria/docs', 'name' => 'plano.dwg'])->assertCreated();

        $this->patchJson('/api/v1/files/public/move', [
            'path' => 'carpinteria/docs/plano.dwg',
            'new_path' => 'carpinteria/docs/plano.php',
        ])->assertUnprocessable();
    }

    public function test_rejects_invalid_names(): void
    {
        foreach (['../a.jpg', 'a/b.jpg', '.htaccess', 'foto.php.jpg', 'a b.jpg'] as $name) {
            $this->upload('private', ['directory' => 'carpinteria', 'name' => $name])->assertUnprocessable();
        }
    }

    #[DataProvider('visibilities')]
    public function test_lists_and_moves_files(string $visibility): void
    {
        $this->upload($visibility, ['directory' => 'carpinteria/docs', 'name' => 'a.txt'], 'hola');
        $this->upload($visibility, ['directory' => 'carpinteria/docs/sub', 'name' => 'b.txt'], 'chau');
        $url = "/api/v1/files/{$visibility}";

        $this->getJson("{$url}/list?directory=carpinteria/docs")->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.path', 'carpinteria/docs/a.txt')
            ->assertJsonPath('data.0.size', 4);
        $this->getJson("{$url}/list?directory=carpinteria/docs&recursive=1")->assertOk()->assertJsonCount(2, 'data');
        $this->getJson("{$url}/list?directory=carpinteria/nada")->assertNotFound();
        $this->getJson("{$url}/list")->assertUnprocessable();

        $move = ['path' => 'carpinteria/docs/a.txt'];
        $this->patchJson("{$url}/move", $move + ['new_path' => 'carpinteria/docs/sub/b.txt'])->assertConflict();
        $this->patchJson("{$url}/move", $move + ['new_path' => 'carpinteria/otra/c.txt'])->assertOk()
            ->assertJsonPath('data.path', 'carpinteria/otra/c.txt')
            ->assertJsonPath('data.visibility', $visibility);

        Storage::disk(self::DISKS[$visibility])->assertMissing('carpinteria/docs/a.txt');
        Storage::disk(self::DISKS[$visibility])->assertExists('carpinteria/otra/c.txt');
    }

    #[DataProvider('visibilities')]
    public function test_manages_folders(string $visibility): void
    {
        $this->withToken(self::TOKEN);
        $url = "/api/v1/files/{$visibility}/folders";

        $this->postJson($url, ['path' => 'carpinteria/images/camas'])->assertCreated()
            ->assertJsonPath('data.parent', 'carpinteria/images');
        $this->postJson($url, ['path' => 'carpinteria/images/camas'])->assertConflict();
        $this->upload($visibility, ['directory' => 'carpinteria/images/camas', 'name' => 'a.jpg'])->assertCreated();
        $this->getJson("{$url}?directory=carpinteria/images")->assertOk()->assertJsonPath('data.0.files_count', 1);

        $this->patchJson($url, ['path' => 'carpinteria/images'])->assertUnprocessable();
        $this->patchJson($url, ['path' => 'carpinteria/images', 'new_path' => 'carpinteria/images/x'])->assertUnprocessable();
        $this->patchJson($url, ['path' => 'carpinteria/images/camas', 'new_path' => 'carpinteria/fotos'])->assertOk();
        Storage::disk(self::DISKS[$visibility])->assertExists('carpinteria/fotos/a.jpg');

        $this->deleteJson("{$url}?path=carpinteria/fotos")->assertConflict();
        $this->deleteJson("{$url}?path=carpinteria/fotos&force=1")->assertOk();
        $this->deleteJson("{$url}?path=carpinteria&force=1")->assertForbidden();
        Storage::disk(self::DISKS[$visibility])->assertMissing('carpinteria/fotos/a.jpg');
    }

    public function test_management_requires_token(): void
    {
        $this->getJson('/api/v1/files/public/list?directory=carpinteria')->assertUnauthorized();
        $this->patchJson('/api/v1/files/public/move')->assertUnauthorized();
        $this->deleteJson('/api/v1/files/public/folders?path=carpinteria/a')->assertUnauthorized();
    }

    #[DataProvider('visibilities')]
    public function test_billing_folder_stays_reserved(string $visibility): void
    {
        $disk = self::DISKS[$visibility];
        Storage::disk($disk)->put('billing/x/a.xml', '<a/>');
        Storage::disk($disk)->put('carpinteria/docs/a.txt', 'a');
        $this->withToken(self::TOKEN);
        $url = "/api/v1/files/{$visibility}";

        foreach (['billing', 'Billing/x'] as $folder) {
            $this->getJson("{$url}/list?directory={$folder}&recursive=1")->assertForbidden();
            $this->getJson("{$url}/folders?directory={$folder}")->assertForbidden();
            $this->postJson("{$url}/folders", ['path' => $folder.'/n'])->assertForbidden();
            $this->patchJson("{$url}/folders", ['path' => $folder, 'new_path' => 'carpinteria/b'])->assertForbidden();
            $this->patchJson("{$url}/folders", ['path' => 'carpinteria/docs', 'new_path' => $folder.'/n'])->assertForbidden();
            $this->deleteJson("{$url}/folders?path={$folder}&force=1")->assertForbidden();
        }

        $this->patchJson("{$url}/move", ['path' => 'billing/x/a.xml', 'new_path' => 'carpinteria/a.xml'])->assertForbidden();
        $this->patchJson("{$url}/move", ['path' => 'carpinteria/docs/a.txt', 'new_path' => 'billing/x/b.txt'])->assertForbidden();
        $this->upload($visibility, ['directory' => 'billing/x', 'name' => 'a.xml'])->assertForbidden();
        $this->deleteJson("{$url}?path=billing/x/a.xml")->assertForbidden();

        Storage::disk($disk)->assertExists('billing/x/a.xml');
        $this->getJson('/api/v1/billing/files/verify')->assertUnprocessable();
    }

    public function test_billing_accepts_the_qr_image_in_its_own_folder(): void
    {
        $png = UploadedFile::fake()->image('qr.png', 10, 10)->getContent();
        $data = [
            'ruc' => '20123456789', 'sistema' => 'tienda', 'entorno_sunat' => 'beta', 'fecha_emision' => '2026-12-24',
            'tipo_comprobante' => '03', 'identificador' => 'B001-1', 'tipo_archivo' => 'qr',
        ];
        $path = '20123456789/tienda/beta/2026/12/24/boletas/B001-1/qr/20123456789-03-B001-1-QR.png';

        $result = app(BillingStorageService::class)->store(
            UploadedFile::fake()->createWithContent('20123456789-03-B001-1-QR.png', $png), $data, hash('sha256', $png),
        );

        $this->assertSame("billing/{$path}", $result['file']['path']);
        Storage::disk('billing')->assertExists($path);
    }

    public function test_public_reads_are_limited_only_without_token(): void
    {
        $url = '/api/v1/files/public/exists?path=carpinteria/a.jpg';

        for ($i = 0; $i < 60; $i++) {
            $this->getJson($url)->assertOk();
        }

        $this->getJson($url)->assertTooManyRequests();
        $this->withToken(self::TOKEN)->getJson($url)->assertOk();
    }

    private function upload(string $visibility, array $data, ?string $content = null): TestResponse
    {
        $file = $content === null
            ? UploadedFile::fake()->create('foto.jpg', 2)
            : UploadedFile::fake()->createWithContent('a.txt', $content);

        return $this->withToken(self::TOKEN)->post(
            "/api/v1/files/{$visibility}/upload",
            $data + ['file' => $file],
            ['Accept' => 'application/json'],
        );
    }
}
