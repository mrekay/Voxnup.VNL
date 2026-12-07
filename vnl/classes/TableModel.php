<?php


abstract class TableModel extends \Illuminate\Database\Eloquent\Model
{

    protected $foreign_keys = [];
    protected $primaryKey = 'id';
    const DELETED_AT = 'deleted_at';
    const UPDATED_AT = 'updated_at';
    const CREATED_AT =  'created_at';

    public static function tableName(string $as)
    {
        return with(new static)->getTable() . (!empty($as) ? " as " . $as : "");
    }

    public function getBelongTable($key)
    {
        return $this->belongsTo($this->foreign_keys[$key]['class'], $this->foreign_keys[$key]['column'])->get();
    }

    protected static function setFilterDefault($filters_default, $filters)
    {
        $filters_changed = $filters_default;

        /* eğer filtre gelmedi ise procedure'de olduğu gibi 1=1 yapmaya gerek yok
           direkt filtre göndermeyeceğiz*/
        if (!empty($filters)) {

            foreach ($filters as $key => $filter) {
                if (!isset($filters_changed[$key])) throwErrorMessage("İç Veritabanı Hatası : Geçerli Filtre Gelmedi (" . $key . ")");

                $allowZero = !empty($filters_changed[$key]['zero']);
                $value     = (is_array($filter) && array_key_exists('value', $filter)) ? $filter['value'] : $filter;

                /* 4.0.0: Operatör YALNIZ $columns'tan gelir. Önceden uzun biçimdeki
                   'operator' anahtarı haritadakini eziyordu; filtre dizisi çoğu
                   zaman istekten geldiği için istemci '=' yerine 'regexp', '<>' ya
                   da '>' seçebiliyordu (ReDoS, "hepsini getir", aralık taraması).
                   Haritadakiyle aynı operatörü yazmak hâlâ serbest (eski çağrılar
                   bozulmasın); farklısı istenirse istek düşer — sessizce yok
                   saymak, 'between' bekleyen bir çağrıyı '=' ile çalıştırıp boş
                   liste döndürmek olurdu. */
                $declared = strtolower((string)($filters_changed[$key]['operator'] ?? '='));
                if (is_array($filter) && array_key_exists('operator', $filter) && $filter['operator'] !== null
                    && (!is_string($filter['operator']) || strtolower($filter['operator']) !== $declared)) {
                    throwErrorMessage("İç Veritabanı Hatası : Geçerli Filtre Gelmedi (" . $key . ")");
                }

                /* 4.0.0: Değer tek bir değer olmalı. ?ad[]=x gibi bir istek diziyi
                   buraya taşır; like/between'de strtolower/explode TypeError ile
                   500 veriyordu, '='de ise Eloquent dizinin ilk elemanını sessizce
                   alıyordu. Tanımsız anahtarla aynı biçimde reddedilir. */
                if (self::filterHasValue($value, $allowZero) && !self::isFilterScalar($value)) {
                    throwErrorMessage("İç Veritabanı Hatası : Geçerli Filtre Gelmedi (" . $key . ")");
                }

                if (self::filterHasValue($value, $allowZero)) {
                    $filters_changed[$key]['name'] = $filters_changed[$key]['name'] ?? $key;
                    $filters_changed[$key]['operator'] = $filters_changed[$key]['operator'] ?? null;
                    $filters_changed[$key]['value'] = $value;
                }
            }

            /* boş filtreleri göndermesini engelliyoruz */
            foreach ($filters_changed as $key=>$changedFilter){
                if (!array_key_exists('value', $changedFilter)
                    || !self::filterHasValue($changedFilter['value'], !empty($changedFilter['zero']))) {
                    unset($filters_changed[$key]);
                }
            }

            return $filters_changed;
        }

        return [];
    }

    protected static function selectListQuery($columns = [],$filters = [], $extras = [])
    {
        $extras_default = array(
            'begin' => 0,
            'limit' => -1,
            'order' => '',
            'order_by' => 'asc'
        );
        $extras = empty($extras) ? $extras_default : array_merge($extras_default, $extras);

        /* 4.2.0: 'required' => true işaretli anahtar VERİLMİŞ ama değeri boşsa
           (0, '0', '', null — 'zero' => true ise 0 geçerlidir) sorgu hiçbir
           satır döndürmez. Varsayılan "boş = filtre yok" sözleşmesi liste
           ekranlarının "0 = tümü" seçimine dayanır ve korunur; ama sahiplik
           ya da kimlik süzen bir anahtarda (user_id, api_key) boş değer
           bütün tabloyu döndürüyordu. */
        $required = self::emptyRequiredFilter($columns, $filters);

        $filters = self::setFilterDefault($columns, $filters);

        $query = self::query();

        if ($required) {
            $query->whereRaw('1 = 0');
        }

        if ($extras['begin'])
            $query->offset($extras['begin']);

        if ($extras['limit'])
            $query->limit($extras['limit']);

        if (!empty($extras['order']) && !empty($columns[$extras['order']]))
            $query->orderBy($columns[$extras['order']]['name']??$extras['order'],$extras['order_by']);

        foreach ($filters as $key => $filter) {
            if (self::filterHasValue($filter['value'] ?? null, !empty($filter['zero']))) {

                $operator = strtolower($filter['operator'] ?? '=');
                $value    = $filter['value'] ?? $filter;
                $column   = $filter['name'];

                if($operator === 'between'){
                    $range = explode('|', $value, 2);
                    if (count($range) === 2) {
                        $query->whereBetween($column, [$range[0], $range[1]]);
                    }
                }else if($operator === 'like'){
                    /* 4.0.0: Aranan metin LIKE deseni değil, düz metindir: "50%"
                       araması "50 ile başlayan her şey" değil, "50%" demektir. */
                    $query->whereRaw("LOWER($column) LIKE ? ESCAPE '!'", ['%' . self::escapeLike(strtolower((string)$value)) . '%']);
                }else if($operator === 'ilike'){//büyük küçük harf duyarlılığını yok sayar (SADECE POSTGRESQL'de kullanılabilir)
                    $query->whereRaw("$column ILIKE ? ESCAPE '!'", ['%' . self::escapeLike((string)$value) . '%']);
                }else{
                    $query->where($column, $operator, $value);
                }

            }
        }
        return $query;
    }

    /**
     * Filtre değeri uygulanacak kadar dolu mu?
     *
     * Varsayılan davranış 3.3 ile aynıdır: empty() olan değer (0, '0',
     * false, '', null, []) filtre sayılmaz — select'lerin "0 = tümü"
     * sözleşmesi buna dayanıyor. 3.4.0: filtre haritasında 'zero' => true
     * yazan anahtar için 0 / '0' / false GEÇERLİ değerdir:
     *
     *   'status' => ['name' => 'tbl_x.status', 'zero' => true]
     *   X::SelectList(['status' => 0])   // yalnız status = 0 olanlar
     *
     * null, '' ve [] her durumda "filtre yok" demektir.
     */
    protected static function filterHasValue($value, bool $allowZero): bool
    {
        if ($value === null || $value === '' || $value === []) {
            return false;
        }

        if ($allowZero && ($value === 0 || $value === '0' || $value === false || $value === 0.0)) {
            return true;
        }

        return !empty($value);
    }

    /**
     * Verilen filtrelerde değeri boş kalmış bir 'required' anahtar var mı
     * (4.2.0)? Anahtar hiç verilmediyse zorunluluk yoktur.
     */
    protected static function emptyRequiredFilter($columns, $filters): bool
    {
        if (!is_array($filters) || !is_array($columns)) {
            return false;
        }

        foreach ($filters as $key => $filter) {
            if (empty($columns[$key]['required'])) {
                continue;
            }

            $value = (is_array($filter) && array_key_exists('value', $filter)) ? $filter['value'] : $filter;

            if (!self::filterHasValue($value, !empty($columns[$key]['zero']))) {
                return true;
            }
        }

        return false;
    }

    /**
     * 4.0.0: Filtre değeri olarak kabul edilen tek değerler: sayı, metin,
     * bool ve metne çevrilebilen nesne (Carbon gibi). Dizi ve diğer nesneler
     * reddedilir.
     */
    protected static function isFilterScalar($value): bool
    {
        return is_scalar($value) || $value instanceof \Stringable;
    }

    /**
     * 4.0.0: LIKE joker karakterlerini (% ve _) düz metne çevirir.
     *
     * Kaçış karakteri ters bölü değil '!' ve sorguda ESCAPE '!' ile açıkça
     * söylenir: MySQL'in NO_BACKSLASH_ESCAPES kipinde ters bölü LIKE'ta kaçış
     * olmaktan çıkar ve SQL'e ESCAPE '\\' yazmak da kipe göre farklı okunur.
     * '!' hiçbir kipte, hiçbir veritabanında (MySQL, PostgreSQL, SQLite,
     * SQL Server) özel değildir; ters bölü de bu sayede düz karakter kalır.
     * 4.1.0: '[' de kaçırılır — SQL Server'da [abc] bir karakter kümesidir.
     */
    protected static function escapeLike(string $value): string
    {
        return strtr($value, ['!' => '!!', '%' => '!%', '_' => '!_', '[' => '![']);
    }

    /**
     * Tek kayıt.
     *
     * 4.2.0: Verilen anahtarlardan birinin değeri boşsa (0, '0', '', null;
     * $columns'ta 'zero' => true olan anahtarda 0 geçerlidir) null döner.
     * Önceden boş filtre sorgudan düşüyor ve Select(['id' => 0]) ya da
     * Select(['api_key' => '']) tablonun İLK satırını — çoğu zaman ilk
     * yöneticiyi — döndürüyordu. Hiç filtre verilmeyen Select() eskisi gibi
     * ilk satırı döndürür.
     */
    public static function Select($filter = null)
    {
        if (is_array($filter) && $filter !== []) {
            /* 'zero' bilgisi modelin $columns'ından; private tanımlayan ya da
               hiç tanımlamayan modelde boş harita (0 da boş sayılır). */
            try {
                $columns = property_exists(static::class, 'columns') && is_array(static::$columns) ? static::$columns : [];
            } catch (Error $e) {
                $columns = [];
            }

            foreach ($filter as $key => $value) {
                $value = (is_array($value) && array_key_exists('value', $value)) ? $value['value'] : $value;

                if (!self::filterHasValue($value, !empty($columns[$key]['zero']))) {
                    return null;
                }
            }
        }

        return static::SelectList($filter, ['limit' => 1])->first();
    }

    public abstract static function SelectList($filters, $extras);


}