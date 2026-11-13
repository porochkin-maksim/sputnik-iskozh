<?php declare(strict_types=1);

namespace Tests\Unit\App\Services\OData;

use App\Services\OData\ODataReferenceService;
use Core\Contracts\ODataGatewayInterface;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ODataReferenceServiceTest extends TestCase
{
    private const string METADATA_XML = <<<'XML'
        <?xml version="1.0" encoding="utf-8"?>
        <edmx:Edmx xmlns:edmx="http://schemas.microsoft.com/ado/2007/06/edmx">
          <edmx:DataServices>
            <Schema xmlns="http://schemas.microsoft.com/ado/2009/11/edm">
              <EnumType Name="ВидыОперацийПоступлениеДенежныхСредств" UnderlyingType="Edm.Int32">
                <Member Name="ЦелевоеФинансирование"/>
                <Member Name="ПрочееРасчетыСКонтрагентами"/>
                <Member Name="ВзносНаличными"/>
              </EnumType>
            </Schema>
          </edmx:DataServices>
        </edmx:Edmx>
        XML;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function makeApiMock(): ODataGatewayInterface
    {
        $api = $this->createMock(ODataGatewayInterface::class);
        $api->method('metadata')->willReturn(self::METADATA_XML);

        return $api;
    }

    public function test_refresh_fetches_catalogs_operations_and_writes_cache(): void
    {
        $api = $this->makeApiMock();
        $api->expects($this->exactly(3))
            ->method('list')
            ->willReturnOnConsecutiveCalls(
                ['value' => [
                    ['Ref_Key' => 'g1', 'Description' => 'Членские взносы', 'DeletionMark' => false],
                    ['Ref_Key' => 'g2', 'Description' => 'Удалённое', 'DeletionMark' => true],
                ]],
                ['value' => [
                    ['Ref_Key' => 'c1', 'Description' => 'Электроэнергия', 'DeletionMark' => false],
                ]],
                ['value' => [
                    ['Ref_Key' => 'a1', 'Description' => 'Получение целевого финансирования', 'DeletionMark' => false],
                ]],
            )
        ;

        $service = new ODataReferenceService($api);
        $data    = $service->refresh();

        $this->assertArrayHasKey('updated_at', $data);
        $this->assertSame('g1', $data['основания'][0]['value']);
        $this->assertSame('Членские взносы', $data['основания'][0]['label']);
        $this->assertCount(1, $data['основания'], 'Элементы с DeletionMark=true должны отфильтровываться');
        $this->assertSame('c1', $data['договоры'][0]['value']);
        $this->assertSame('a1', $data['статьи'][0]['value']);
        $this->assertSame('Получение целевого финансирования', $data['статьи'][0]['label']);
        $this->assertSame('ЦелевоеФинансирование', $data['операции'][0]['value']);
        $this->assertSame('ПрочееРасчетыСКонтрагентами', $data['операции'][1]['value']);

        Storage::disk('local')->assertExists('odata-references.json');
    }

    public function test_references_reads_from_cache_without_api(): void
    {
        $api = $this->makeApiMock();
        $api->method('list')->willReturn(['value' => []]);

        $service = new ODataReferenceService($api);
        $service->refresh();

        $api->expects($this->never())->method('list');
        $api->expects($this->never())->method('metadata');

        $data = $service->references();

        $this->assertArrayHasKey('основания', $data);
        $this->assertArrayHasKey('договоры', $data);
        $this->assertArrayHasKey('статьи', $data);
        $this->assertArrayHasKey('операции', $data);
    }

    public function test_references_refreshes_when_cache_missing(): void
    {
        $api = $this->makeApiMock();
        $api->expects($this->exactly(3))
            ->method('list')
            ->willReturn(['value' => []])
        ;

        $service = new ODataReferenceService($api);
        $data    = $service->references();

        $this->assertArrayHasKey('основания', $data);
        $this->assertArrayHasKey('договоры', $data);
        $this->assertArrayHasKey('статьи', $data);
        $this->assertArrayHasKey('операции', $data);
    }

    public function test_fetch_catalog_ignores_malformed_rows(): void
    {
        $api = $this->makeApiMock();
        $api->method('list')->willReturnOnConsecutiveCalls(
            ['value' => [
                ['Ref_Key' => '', 'Description' => 'Пустой ключ'],
                ['Ref_Key' => 'g1'],
                ['Description' => 'Без ключа'],
            ]],
            ['value' => []],
            ['value' => []],
        );

        $service = new ODataReferenceService($api);
        $data    = $service->refresh();

        $this->assertSame([], $data['основания']);
    }
}
