<?php

/**
 * VnlTableRequest bellek yolu sütun listesi (4.2.0).
 *
 * Satırlar ham kayıttan gelse bile (password taşıyan stdClass) istemci
 * listede olmayan bir sütunu ne değer listesiyle ne filtreyle okuyabilir.
 */
final class VnlTableMemoryColumnsTest extends VnlTestCase
{
    private function rows(): array
    {
        return [
            (object)['id' => 1, 'ad' => 'Ali',  'password' => '$2y$10$aaa'],
            (object)['id' => 2, 'ad' => 'Veli', 'password' => '$2y$10$bbb'],
        ];
    }

    private function request(array $post, ?array $columns): VnlTableRequest
    {
        $req = new class($post) extends Request {
            public function __construct(private array $data) {}
            public function post($key, $default = null) { return array_key_exists($key, $this->data) ? $this->data[$key] : $default; }
        };

        return VnlTableRequest::from($req, $columns);
    }

    public function testFilterOnUnlistedColumnIsIgnored(): void
    {
        $filters = ['password' => ['cond' => ['op' => 'startsWith', 'value' => '$2y$10$a']]];

        $open = $this->request(['filters' => $filters], null);
        $this->assertSame(1, count($open->filterRows($this->rows())), 'listesiz: eski davranış');

        $closed = $this->request(['filters' => $filters], ['id', 'ad']);
        $this->assertSame(2, count($closed->filterRows($this->rows())), 'listede yok: filtre uygulanmaz');
    }

    public function testFilterOnListedColumnStillWorks(): void
    {
        $t = $this->request(['filters' => ['ad' => ['cond' => ['op' => 'equals', 'value' => 'Ali']]]], ['id', 'ad']);

        $this->assertSame(1, count($t->filterRows($this->rows())));
    }

    public function testDistinctGroupPivotRejectUnlistedColumn(): void
    {
        $t = $this->request(['op' => 'distinct', 'col' => 'password'], ['id', 'ad']);
        $this->assertThrows(fn() => $t->distinctFrom($this->rows()), VnlHttpException::class, 'distinct');

        $t = $this->request(['op' => 'group', 'by' => 'password'], ['id', 'ad']);
        $this->assertThrows(fn() => $t->groupFrom($this->rows()), VnlHttpException::class, 'group');

        $t = $this->request(['op' => 'pivot', 'pivot' => ['rows' => 'ad', 'cols' => 'password', 'col' => '', 'fn' => 'count']], ['id', 'ad']);
        $this->assertThrows(fn() => $t->pivot($this->rows()), VnlHttpException::class, 'pivot cols');

        $t = $this->request(['op' => 'pivot', 'pivot' => ['rows' => 'ad', 'cols' => 'id', 'col' => 'password', 'fn' => 'count']], ['id', 'ad']);
        $this->assertThrows(fn() => $t->pivot($this->rows()), VnlHttpException::class, 'pivot col');
    }

    public function testPivotOnListedColumnsWorks(): void
    {
        $t = $this->request(['op' => 'pivot', 'pivot' => ['rows' => 'ad', 'cols' => 'id', 'col' => '', 'fn' => 'count']], ['id', 'ad']);

        $this->assertSame(2, count($t->pivot($this->rows())['rows']));
    }

    public function testMappedColumnsUseClientName(): void
    {
        $t = $this->request(['op' => 'distinct', 'col' => 'city'], ['ad' => 'name']);
        $this->assertThrows(fn() => $t->distinctFrom([['ad' => 'x', 'city' => 'y']]), VnlHttpException::class);
    }
}
