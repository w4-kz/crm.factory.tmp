<?
namespace OneBit\HalykMarket\Services;

use OneBit\HalykMarket\Config;

class OrderFetcher
{
    const API_URL = 'https://api-internal.halykmarket.com';
    protected string $url;
    private array $filter = [];
    private array $allowedFilter = ['iin', 'orderNumber'];
    private $limit = false;
    private int $size = 10;
    private int $page = 0;
    private int $fetched = 0;
    private array $buffer = [];
    private array $lastResponseMeta = [];
    private $ctx = null;
    private array $error = [];
    private int $timeout = 180;

    public function __construct(array $options)
    {
        $this->url = self::API_URL;

        if (!empty($options['filter']) && is_array($options['filter'])) {
            $this->filter = array_intersect_key($options['filter'], array_flip($this->allowedFilter));
        }

        if (!empty($options['limit']) && intval($options['limit']) > 0) {
            $this->limit = intval($options['limit']);
        }

        if (!empty($options['size']) && intval($options['size']) > 0) {
            $this->size = intval($options['size']);
        }

        if (!empty($options['page']) && intval($options['page']) >= 1) {
            $this->page = intval($options['page']);
            $this->page--;
        }

        $this->ctx = stream_context_create(['http'=>
            [
                'timeout' => $this->timeout,
            ]
        ]);
    }

    public function fetch()
    {
		if (file_exists($_SERVER['DOCUMENT_ROOT'] . '/local/modules/onebit.halykmarket/stop.txt'))
        {
            echo 'stop';
            exit();
        }

		while (empty($this->buffer)) {
            if (!$this->fetchBatch()) {
                return false; // No more data
            }
        }

        if ($this->limit !== null && $this->fetched >= $this->limit) {
            return false;
        }

        $this->fetched++;
        return array_shift($this->buffer);
    }

    public function fetchAll(): array
    {
        $allItems = [];
        while ($batch = $this->fetchBatch()) {
            $allItems = array_merge($allItems, $batch);

            if ($this->limit !== null && count($allItems) >= $this->limit) {
                return array_slice($allItems, 0, $this->limit);
            }
        }

        return $allItems;
    }

    public function getLastError(): array
    {
        return $this->error;
    }

    private function fetchBatch(): array
    {
        if (file_exists($_SERVER['DOCUMENT_ROOT'] . '/local/modules/onebit.halykmarket/stop.txt'))
        {
            echo 'stop';
            exit();
        }

        if ($this->lastResponseMeta && ($this->lastResponseMeta['last'] || $this->lastResponseMeta['totalPages'] <= $this->page)) return [];

        $url = "{$this->url}/crm/order?" . http_build_query($this->filter) .
            "&page={$this->page}&size={$this->size}";

        if (function_exists('curl_version'))
        {
            $ch = curl_init($url);

            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $this->timeout,
                CURLOPT_FAILONERROR => true,
            ]);

            $response = curl_exec($ch);

            if ($response === false)
            {
                $this->error = [
                    'code' => 'CURL_ERROR',
                    'message' => curl_error($ch),
                    'error_code' => curl_errno($ch)
                ];
            }

            curl_close($ch);
        }
        else
        {
            $response = file_get_contents($url, false, $this->ctx);

            if (!$response)
                $this->error = ['code' => 'REQUEST_FAILED', 'message' => 'file_get_contents() returned false'];
        }

        if (!$response) return [];

        $data = json_decode($response, true);

        if (empty($data['content']) || !is_array($data['content'])) {
            return [];
        }

        $this->lastResponseMeta = [
            'url' => $url,
            'totalPages' => $data['totalPages'] ?? null,
            'totalElements' => $data['totalElements'] ?? null,
            'last' => $data['last'] ?? null,
            'numberOfElements' => $data['numberOfElements'] ?? null,
            'first' => $data['first'] ?? null,
            'number' => $data['number'] ?? null,
            'size' => $data['size'] ?? null,
        ];

        $this->formatDates($data['content']);

        $this->buffer = $data['content'];
        $this->page++;
        return $this->buffer;
    }

    public function getMeta(): array
    {
        return $this->lastResponseMeta;
    }

    private function formatDates(array &$orders)
    {
        foreach ($orders as &$item)
        {
            if (isset($item['orderDate']) && !empty($item['orderDate']) && is_numeric($item['orderDate']))
            {
                $milliseconds = $item['orderDate'];
                $seconds = $milliseconds / 1000;

                $item['orderDate'] = date("d.m.Y H:i:s", $seconds); 
            }
        }
    }
}
?>