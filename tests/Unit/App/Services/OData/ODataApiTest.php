<?php declare(strict_types=1);

namespace Tests\Unit\App\Services\OData;

use App\Services\OData\ODataApi;
use App\Services\OData\ODataConfig;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ODataApiTest extends TestCase
{
    private ODataApi $api;

    protected function setUp(): void
    {
        parent::setUp();

        $this->api = new ODataApi(new ODataConfig('https://1c.test/odata', 'user', 'pass'));
    }

    public function test_delete_of_already_missing_document_is_success(): void
    {
        Http::fake(['*' => Http::response(['odata.error' => ['code' => '-1']], 404)]);

        $this->assertSame([], $this->api->deleteDocument('Document_X', 'guid-1'));
    }

    public function test_delete_fails_on_server_error(): void
    {
        Http::fake(['*' => Http::response('boom', 500)]);

        $this->expectException(RequestException::class);

        $this->api->deleteDocument('Document_X', 'guid-1');
    }
}
