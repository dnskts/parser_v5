<?php
/**
 * Случайный тестовый заказ для кнопки «Тестовый запрос».
 * Не читает XML: берёт случайные записи справочников и новый номер.
 */

require_once __DIR__ . '/Utils.php';
require_once __DIR__ . '/ApiSender.php';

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
     * @param array  $options segments, amount, supplier_fee_on, supplier_fee, commission_on, commission, status, penalty
     * @return array order, file
     * @throws Exception
     */
    public function build($type, $supplierFolder, $options = array())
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
        $segments = isset($options['segments']) ? (int)$options['segments'] : mt_rand(1, 3);
        if ($segments < 1) {
            $segments = 1;
        }
        if ($segments > 3) {
            $segments = 3;
        }
        $amount = $this->moneyOrRandom(isset($options['amount']) ? $options['amount'] : null, 1, 1000);
        $status = (isset($options['status']) && $options['status'] === 'возврат') ? 'возврат' : 'продажа';
        $penalty = isset($options['penalty']) ? (float)$options['penalty'] : 0;
        if ($penalty < 0) {
            $penalty = 0;
        }
        $supplierFee = !empty($options['supplier_fee_on'])
            ? $this->moneyOrRandom(isset($options['supplier_fee']) ? $options['supplier_fee'] : null, 50, 200)
            : null;
        $commission = !empty($options['commission_on'])
            ? $this->moneyOrRandom(isset($options['commission']) ? $options['commission'] : null, 50, 200)
            : null;
        $now = date('YmdHis');
        $supplier = $this->supplierRef($supplierFolder);
        $agent = $this->fixedAgent();
        $currency = $this->ruble();

        $product = array(
            'UID' => Utils::productUID($supplierFolder, $number),
            'NUMBER' => $number,
            'ISSUE_DATE' => $now,
            'RESERVATION_NUMBER' => $invoice,
            'BOOKING_AGENT' => $agent,
            'AGENT' => $agent,
            'STATUS' => $status,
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
            'PENALTY' => ($status === 'возврат') ? $penalty : 0,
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
            'COMMISSIONS' => $this->buildCommissions($supplierFee, $commission)
        );
        if ($status === 'возврат') {
            $refundAmount = $amount - $penalty;
            if ($refundAmount < 0) {
                $refundAmount = 0;
            }
            $product['REFUND'] = array(
                'DATA' => $now,
                'AMOUNT' => $refundAmount,
                'EQUIVALENT_AMOUNT' => $refundAmount,
                'FEE_CLIENT' => 0,
                'FEE_VENDOR' => 0,
                'PENALTY_CLIENT' => $penalty,
                'PENALTY_VENDOR' => $penalty
            );
        }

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
            $product['PRODUCT_TYPE'] = array('NAME' => 'ЖДбилет', 'CODE' => '000000002');
            $product['CARRIER'] = ApiSender::RAIL_CARRIER_UID;
            $product['SEGMENTS'] = $this->buildRailSegments($segments);
            $product['CONJ_COUNT'] = count($product['SEGMENTS']);
        } else {
            $airline = $this->randomRef('airlines');
            $coupons = $this->buildAirCoupons($airline, $segments);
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
    private function buildAirCoupons($airline, $count)
    {
        $stops = $this->pickDistinct('airports', $count + 1, 'air');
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
    private function buildRailSegments($count)
    {
        $stops = $this->pickDistinct('airports', $count + 1, 'rail');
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
    private function fixedAgent()
    {
        foreach ($this->loadRef('agents') as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (isset($row['code']) && (string)$row['code'] === '161') {
                $name = isset($row['name']) ? trim((string)$row['name']) : '';
                if ($name === '') {
                    $name = 'Курицын Денис Станиславович';
                }
                return array('CODE' => '161', 'NAME' => $name);
            }
        }
        return array('CODE' => '161', 'NAME' => 'Курицын Денис Станиславович');
    }

    /**
     * @param float|null $supplierFee
     * @param float|null $commission
     * @return array
     */
    private function buildCommissions($supplierFee, $commission)
    {
        $rows = array();
        if ($supplierFee !== null && $supplierFee > 0) {
            $rows[] = array(
                'TYPE' => 'CLIENT',
                'NAME' => 'Сбор поставщика',
                'AMOUNT' => $supplierFee,
                'EQUIVALENT_AMOUNT' => $supplierFee,
                'RATE' => null
            );
        }
        if ($commission !== null && $commission > 0) {
            $rows[] = array(
                'TYPE' => 'VENDOR',
                'NAME' => 'Комиссия поставщика',
                'AMOUNT' => $commission,
                'EQUIVALENT_AMOUNT' => $commission,
                'RATE' => null
            );
        }
        return $rows;
    }

    /**
     * Пустое значение — случайная сумма в диапазоне. Иначе число как есть, но не ниже 0.
     *
     * @param mixed $value
     * @param float $min
     * @param float $max
     * @return float
     */
    private function moneyOrRandom($value, $min, $max)
    {
        if ($value === null || $value === '') {
            return mt_rand((int)$min, (int)$max);
        }
        $number = (float)$value;
        if ($number < 0) {
            $number = 0;
        }
        return $number;
    }

    /**
     * ЖД-вокзал: в названии «ЖД»/«вокзал», либо название целиком капслоком
     * (типично для станций в справочнике; аэропорты обычно в обычном регистре).
     *
     * @param string $name
     * @return bool
     */
    private function isRailPlace($name)
    {
        $name = trim((string)$name);
        if ($name === '') {
            return false;
        }
        if (mb_stripos($name, 'ЖД', 0, 'UTF-8') !== false
            || mb_stripos($name, 'вокзал', 0, 'UTF-8') !== false) {
            return true;
        }
        return $this->isAllCapsName($name);
    }

    /**
     * Название из букв в верхнем регистре (пробелы/цифры/знаки не мешают).
     * Короткие коды из 1–2 букв не считаем вокзалами.
     *
     * @param string $name
     * @return bool
     */
    private function isAllCapsName($name)
    {
        $letters = preg_replace('/[^\p{L}]+/u', '', $name);
        if (!is_string($letters) || $letters === '') {
            return false;
        }
        if (function_exists('mb_strlen') && function_exists('mb_strtoupper')) {
            if (mb_strlen($letters, 'UTF-8') < 3) {
                return false;
            }
            return $letters === mb_strtoupper($letters, 'UTF-8');
        }
        if (strlen($letters) < 3) {
            return false;
        }
        return $letters === strtoupper($letters);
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
    private function pickDistinct($type, $count, $place = null)
    {
        $pool = $this->refPool($type, $place);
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
    private function refPool($type, $place = null)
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
            if ($type === 'airports' && $place === 'air' && $this->isRailPlace($ref['NAME'])) {
                continue;
            }
            if ($type === 'airports' && $place === 'rail' && !$this->isRailPlace($ref['NAME'])) {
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
