<?php
declare(strict_types=1);

namespace LiRocha\Quote;

use InvalidArgumentException;
use RuntimeException;
use JsonException;
use LiRocha\Core\Estimate;

final class QuoteEstimate
{
    public const KEYS = ['estimate_version','estimate_service','frequency','rooms','estimated_price','estimated_time'];
    private const LIMITS = ['name'=>120,'phone'=>40,'email'=>254,'city'=>80,'service'=>120,'message'=>3000];
    private const MAP = ['residential'=>'Residential Cleaning','deep'=>'Deep Cleaning','move'=>'Move In / Move Out','commercial'=>'Commercial Cleaning'];
    private const DISCLAIMER = 'Instant estimate from the rooms you choose. Final price confirmed after a quick walkthrough. A $120 minimum applies. Serving Manchester, Bedford, Goffstown, Hooksett, Auburn, Derry, Nashua & Salem, NH.';

    // PHP normalizes dots/spaces and array suffixes in POST keys. Detect
    // attempts before strict parsing so malformed estimates cannot downgrade.
    public static function attempted(array $post, string $raw): bool
    {
        foreach (array_keys($post) as $key) {
            if (is_string($key) && self::marker($key)) return true;
        }
        foreach (explode('&', $raw) as $pair) {
            $key = urldecode(explode('=', $pair, 2)[0]);
            if (self::marker($key)) return true;
        }
        return false;
    }

    private static function marker(string $key): bool
    {
        $key = explode('[', ltrim($key), 2)[0];
        $key = explode("\0", $key, 2)[0];
        return in_array(str_replace(['.',' '], '_', $key), self::KEYS, true);
    }

    /** @return array<string,string> */
    private static function parse(array $post, string $raw, string $contentType): array
    {
        if (strlen($raw) > 16384) throw new \LengthException('Body too large');
        if (strtolower(trim(explode(';', $contentType, 2)[0])) !== 'application/x-www-form-urlencoded' || $raw === '') {
            throw new InvalidArgumentException('Invalid encoding');
        }
        $allowed = array_merge(array_keys(self::LIMITS), self::KEYS);
        $fields = [];
        foreach (explode('&', $raw) as $pair) {
            $kv = explode('=', $pair, 2);
            if (count($kv) !== 2 || preg_match('/%(?![0-9A-Fa-f]{2})/', $pair)) throw new InvalidArgumentException('Invalid form');
            $key = urldecode($kv[0]); $value = urldecode($kv[1]);
            if (!in_array($key, $allowed, true) || array_key_exists($key, $fields) ||
                !preg_match('//u', $value) || str_contains($value, "\0")) throw new InvalidArgumentException('Invalid form');
            $fields[$key] = $value;
        }
        if (count($fields) !== count($allowed) || count($post) !== count($fields)) throw new InvalidArgumentException('Incomplete estimate');
        foreach ($fields as $key=>$value) {
            if (!array_key_exists($key, $post) || $post[$key] !== $value) throw new InvalidArgumentException('Ambiguous form');
        }
        return $fields;
    }

    /** @return array{message:string,estimate_verified:bool,estimate_version:int,estimated_price:int,estimated_time:string} */
    public static function verify(array $post, string $raw, string $contentType, string $privateDir = '/opt/lirocha-estimate'): array
    {
        $fields = self::parse($post, $raw, $contentType);
        foreach (self::LIMITS as $key=>$limit) {
            $value = $fields[$key];
            if (strlen($value)>$limit) throw new \LengthException('Field too large');
            if ($key!=='message' && (trim($value)==='' || str_contains($value,"\r") || str_contains($value,"\n"))) throw new InvalidArgumentException('Invalid field');
        }
        if (!filter_var(trim($fields['email']), FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Invalid email');
        if ($fields['estimate_version'] !== '1' || !preg_match('/^[1-9][0-9]{0,7}$/D', $fields['estimated_price']) ||
            !isset(self::MAP[$fields['estimate_service']]) || self::MAP[$fields['estimate_service']] !== $fields['service'] ||
            preg_match('/---\s*(?:Verified\s+)?Interactive estimate\s*---|---\s*End estimate\s*---/i', $fields['message'])) {
            throw new InvalidArgumentException('Invalid estimate');
        }
        try {
            $rooms = json_decode($fields['rooms'], false, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) { throw new InvalidArgumentException('Invalid rooms', 0, $e); }
        if (!is_array($rooms) || !array_is_list($rooms) || count($rooms)<1 || count($rooms)>40) throw new InvalidArgumentException('Invalid rooms');
        // Exact compact canonical serialization rules out duplicate keys,
        // alternate numeric representations and ambiguous field ordering.
        $canonical = [];
        foreach ($rooms as $room) {
            if (!is_object($room) || array_keys(get_object_vars($room)) !== ['id','type','size','heavy','position']) throw new InvalidArgumentException('Invalid room');
            $canonical[] = $room;
        }
        if (json_encode($canonical, JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) !== $fields['rooms']) throw new InvalidArgumentException('Noncanonical rooms');

        $marker = $privateDir.'/enabled';
        $configPath = $privateDir.'/estimator-config.json';
        $calculator = $privateDir.'/src/Estimate.php';
        foreach ([$marker,$configPath,$calculator] as $file) {
            if (!is_file($file) || !is_readable($file)) throw new RuntimeException('Estimate unavailable');
        }
        if (file_get_contents($marker) !== "LIROCHA_ESTIMATE_LAB_V1\n") throw new RuntimeException('Estimate unavailable');
        $configRaw = file_get_contents($configPath);
        if ($configRaw === false) throw new RuntimeException('Estimate unavailable');
        $config = json_decode($configRaw,true,16,JSON_THROW_ON_ERROR);
        if (!is_array($config) || ($config['version']??null)!==1) throw new RuntimeException('Estimate unavailable');
        require_once $calculator;
        $result = Estimate::calculate(['version'=>1,'rooms'=>$rooms,'service'=>$fields['estimate_service'],
            'frequency'=>$fields['frequency'],'city'=>$fields['city'],'estimated_price'=>(int)$fields['estimated_price']]);
        if ($result['time'] !== $fields['estimated_time']) throw new InvalidArgumentException('Time mismatch');

        $labels = array_column($config['ROOMS'],'label','type');
        $lines = ['--- Verified interactive estimate ---',
            $config['SERVICE_LABEL'][$fields['estimate_service']].' · '.$config['FREQ_LABEL'][$fields['frequency']].' · '.$fields['city']];
        foreach ($result['groups'] as $group) {
            $r = $group['room'];
            $lines[] = $group['count'].'× '.$labels[$r['type']].' ('.$r['size'].($r['heavy']?', Heavy':'').')';
        }
        $lines[] = 'Estimated time on site: '.$result['time'];
        $lines[] = 'Estimated price: $'.$result['price'];
        $lines[] = self::DISCLAIMER;
        $lines[] = '--- End estimate ---';
        $message = ($fields['message']===''?'':$fields['message']."\n\n").implode("\n",$lines);
        if (strlen($message)>3000) throw new \LengthException('Message too large');
        return ['message'=>$message,'estimate_verified'=>true,'estimate_version'=>1,'estimated_price'=>$result['price'],'estimated_time'=>$result['time']];
    }
}
