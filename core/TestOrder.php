<?php
/**
 * Случайный тестовый заказ для кнопки «Тестовый запрос».
 * Не читает XML: берёт случайные записи справочников и новый номер.
 */

require_once __DIR__ . '/Utils.php';

class TestOrder
{
    const TRAVELLER = 'Тестов Тест Тестович';

    /** @var string */
    private $referencesDir;

    /** @var string prod|test */
    private $uidProfile;

    /**
     * @param string $referencesDir
     * @param string $uidProfile
     */
    public function __construct($referencesDir, $uidProfile)
    {
        $this->referencesDir = rtrim($referencesDir, '/\\');
        $this->uidProfile = strtolower(trim((string)$uidProfile)) === 'test' ? 'test' : 'prod';
    }

    /**
     * @param string $type air|rail|emd|hotel
     * @param string $supplierFolder
     * @return array order, file
     * @throws Exception
     */
    public function build($type, $supplierFolder)
    {
        $allowed = array('air', 'rail', 'emd', 'hotel');
        if (!in_array($type, $allowed, true)) {
            throw new Exception('Неизвестный тип тестового заказа');
        }
        $supplierFolder = trim((string)$supplierFolder);
        if (!preg_match('/^[a-z0-9_]+$/i', $supplierFolder)) {
            throw new Exception('Некорректный поставщик');
        }

        $invoice = 'TEST' . date('YmdHis') . sprintf('%03d', mt_rand(0, 999));
        $number = $this->randomDigits(10);
        $amount = mt_rand(100, 100000) / 100;
        $now = date('YmdHis');
        $supplier = $this->supplierRef($supplierFolder);
        $agent = $this->randomAgent();
        $currency = $this->ruble();

        $product = array(
            'UID' => Utils::productUID($supplierFolder, $number),
            'NUMBER' => $number,
            'ISSUE_DATE' => $now,
            'RESERVATION_NUMBER' => $invoice,
            'BOOKING_AGENT' => $agent,
            'AGENT' => $agent,
            'STATUS' => 'продажа',
            'TICKET_TYPE' => 'OWN',
            'PASSENGER_AGE' => 'ADULT',
            'PASSENGER_BIRTH_DATE' => '01.01.1990',
            'PASSENGER_GENDER' => 'Мужчина',
            'PASSENGER_DOC_TYPE' => 'Паспорт РФ',
            'PASSENGER_DOC_NUMBER' => '4510' . $this->randomDigits(6),
            'PASSENGER_MIDDLE_NAME' => 'Тестович',
            'PASSENGER_DOC_COUNTRY' => 'RU',
            'PASSENGER_DOC_EXPIRE' => '01.01.2035',
            'CONJ_COUNT' => 1,
            'PENALTY' => 0,
            'SUPPLIER' => $supplier,
            'SUPPLIER_CODE' => $supplierFolder,
            'DISCOUNT' => 0,
            'TRAVELLER' => self::TRAVELLER,
            'CURRENCY' => $currency,
            'TAXES' => array(array(
                'CODE' => '',
                'AMOUNT' => $amount,
                'EQUIVALENT_AMOUNT' => $amount,
                'VAT_RATE' => 0,
                'VAT_AMOUNT' => 0
            )),
            'PAYMENTS' => array(array(
                'TYPE' => 'INVOICE',
                'AMOUNT' => $amount,
                'EQUIVALENT_AMOUNT' => $amount,
                'RELATED_TICKET_NUMBER' => null
            )),
            'COMMISSIONS' => array()
        );

        if ($type === 'hotel') {
            $product['PRODUCT_TYPE'] = array('NAME' => 'Отельный билет', 'CODE' => '000000003');
            $product['HOTEL'] = 'Тестовый отель';
            $product['ROOMS'] = array(array(
                'ROOM_SIZE' => 'Стандарт',
                'NUMBER_OF_PEOPLE' => 1,
                'CHECK_IN_DATE' => date('Ymd', strtotime('+1 day')),
                'CHECK_OUT_DATE' => date('Ymd', strtotime('+2 day')),
                'EQUIVALENT_RATE' => $amount,
                'EQUIVALENT_AMOUNT' => $amount,
                'AMOUNT' => $amount
            ));
        } elseif ($type === 'rail') {
            $product['PRODUCT_TYPE'] = array('NAME' => 'ЖД-билет', 'CODE' => '000000001');
            $product['SEGMENTS'] = $this->buildRailSegments();
            $product['CONJ_COUNT'] = count($product['SEGMENTS']);
        } else {
            $airline = $this->randomRef('airlines');
            $coupons = $this->buildAirCoupons($airline);
            $product['PRODUCT_TYPE'] = array(
                'NAME' => ($type === 'emd') ? 'EMD' : 'Авиабилет',
                'CODE' => '000000001'
            );
            $product['CARRIER'] = $airline;
            $product['SEG_CARRIERS'] = $airline['CODE'];
            $product['FLIGHT_TYPE'] = 'регулярный';
            $product['BAG_ALLOWANCE'] = '1PC';
            $product['COUPONS'] = $coupons;
            $product['CONJ_COUNT'] = count($coupons);
            if ($type === 'emd') {
                $product['EMD_NAME'] = 'EMD';
                $product['RELATED_TICKET_NUMBER'] = $this->randomDigits(10);
            }
        }

        $order = array(
            'UID' => Utils::orderUID($supplierFolder, $invoice),
            'INVOICE_NUMBER' => $invoice,
            'INVOICE_DATA' => $now,
            'CLIENT' => null,
            'TEST_ORDER' => true,
            'SOURCE_FILE' => 'test',
            'PARSED_AT' => date('Y-m-d H:i:s'),
            'PRODUCTS' => array($product)
        );

        $file = 'test_' . $supplierFolder . '_' . $invoice . '_' . date('Ymd_His') . '.json';

        return array('order' => $order, 'file' => $file);
    }

    /**
     * @return array
     */
    private function buildAirCoupons($airline)
    {
        $count = mt_rand(1, 3);
        $stops = $this->pickDistinct('airports', $count + 1);
        $coupons = array();
        $depart = strtotime('+1 day 08:00:00');
        for ($i = 0; $i < $count; $i++) {
            $arr = $depart + 2 * 3600 + mt_rand(0, 3600);
            $coupons[] = array(
                'FLIGHT_NUMBER' => (string)mt_rand(100, 9999),
                'FARE_BASIS' => 'TEST',
                'DEPARTURE_AIRPORT' => $stops[$i],
                'ARRIVAL_AIRPORT' => $stops[$i + 1],
                'CLASS' => 'Y',
                'CLASS_NAME' => 'Эконом',
                'DEPARTURE_DATETIME' => date('YmdHis', $depart),
                'ARRIVAL_DATETIME' => date('YmdHis', $arr),
                'AIRLINE' => $airline
            );
            $depart = $arr + 3 * 3600;
        }
        return $coupons;
    }

    /**
     * @return array
     */
    private function buildRailSegments()
    {
        $count = mt_rand(1, 3);
        $stops = $this->pickDistinct('airports', $count + 1);
        $segments = array();
        $depart = strtotime('+1 day 09:00:00');
        for ($i = 0; $i < $count; $i++) {
            $arr = $depart + 4 * 3600;
            $segments[] = array(
                'TRAIN_NUMBER' => (string)mt_rand(1, 999),
                'CARRIAGE_NUMBER' => sprintf('%02d', mt_rand(1, 15)),
                'PLACES' => array(sprintf('%03d', mt_rand(1, 54))),
                'DEPARTURE_RAILWAY_STATION' => $stops[$i],
                'ARRIVAL_RAILWAY_STATION' => $stops[$i + 1],
                'LOCAL_DEPARTURE_DATETIME' => date('YmdHis', $depart),
                'LOCAL_ARRIVAL_DATETIME' => date('YmdHis', $arr)
            );
            $depart = $arr + 3600;
        }
        return $segments;
    }

    /**
     * @param string $folder
     * @return array
     * @throws Exception
     */
    private function supplierRef($folder)
    {
        $rows = $this->loadRef('suppliers');
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (isset($row['code']) && (string)$row['code'] === $folder) {
                return $this->asRef($row);
            }
        }
        return array('UID' => '', 'CODE' => $folder, 'NAME' => $folder);
    }

    /**
     * @return array
     * @throws Exception
     */
    private function ruble()
    {
        $rows = $this->loadRef('currencies');
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $code = isset($row['code']) ? (string)$row['code'] : '';
            $name = isset($row['name']) ? (string)$row['name'] : '';
            if ($code === 'руб.' || mb_stripos($name, 'рубл', 0, 'UTF-8') !== false) {
                return $this->asRef($row);
            }
        }
        throw new Exception('В справочнике валют нет российского рубля');
    }

    /**
     * @return array
     * @throws Exception
     */
    private function randomAgent()
    {
        $pool = array();
        foreach ($this->loadRef('agents') as $row) {
            if (!is_array($row)) {
                continue;
            }
            $code = isset($row['code']) ? trim((string)$row['code']) : '';
            $name = isset($row['name']) ? trim((string)$row['name']) : '';
            if ($code === '' || $name === '' || isset($row['_hint'])) {
                continue;
            }
            $pool[] = array('CODE' => $code, 'NAME' => $name);
        }
        if (empty($pool)) {
            throw new Exception('В справочнике агентов нет записей');
        }
        return $pool[mt_rand(0, count($pool) - 1)];
    }

    /**
     * @param string $type
     * @return array
     * @throws Exception
     */
    private function randomRef($type)
    {
        $pool = $this->refPool($type);
        return $pool[mt_rand(0, count($pool) - 1)];
    }

    /**
     * @param string $type
     * @param int    $count
     * @return array
     * @throws Exception
     */
    private function pickDistinct($type, $count)
    {
        $pool = $this->refPool($type);
        if (count($pool) < $count) {
            throw new Exception('В справочнике ' . $type . ' меньше ' . $count . ' записей с UID');
        }
        $keys = array_rand($pool, $count);
        if (!is_array($keys)) {
            $keys = array($keys);
        }
        $picked = array();
        foreach ($keys as $key) {
            $picked[] = $pool[$key];
        }
        return $picked;
    }

    /**
     * @param string $type
     * @return array
     * @throws Exception
     */
    private function refPool($type)
    {
        $pool = array();
        foreach ($this->loadRef($type) as $row) {
            if (!is_array($row) || isset($row['_hint'])) {
                continue;
            }
            $ref = $this->asRef($row);
            if ($ref['UID'] === '' || $ref['CODE'] === '') {
                continue;
            }
            $pool[] = $ref;
        }
        if (empty($pool)) {
            throw new Exception('Справочник ' . $type . ' пуст');
        }
        return $pool;
    }

    /**
     * @param array $row
     * @return array
     */
    private function asRef($row)
    {
        $uid = isset($row['uid']) ? trim((string)$row['uid']) : '';
        if ($this->uidProfile === 'test') {
            $uidTest = isset($row['uid_test']) ? trim((string)$row['uid_test']) : '';
            if ($uidTest !== '') {
                $uid = $uidTest;
            }
        }
        $code = isset($row['code']) ? (string)$row['code'] : '';
        $name = isset($row['name']) ? (string)$row['name'] : $code;
        return array('UID' => $uid, 'CODE' => $code, 'NAME' => $name);
    }

    /**
     * @param string $type
     * @return array
     */
    private function loadRef($type)
    {
        $path = $this->referencesDir . DIRECTORY_SEPARATOR . $type . '.json';
        if (!is_file($path)) {
            return array();
        }
        $data = json_decode(file_get_contents($path), true);
        return is_array($data) ? $data : array();
    }

    /**
     * @param int $length
     * @return string
     */
    private function randomDigits($length)
    {
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= (string)mt_rand(0, 9);
        }
        if ($out[0] === '0') {
            $out[0] = (string)mt_rand(1, 9);
        }
        return $out;
    }
}
