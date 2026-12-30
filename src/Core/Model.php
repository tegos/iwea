<?php

namespace Iwea\Core;

use Iwea\Cache\FileCache;
use Iwea\Database\Database;

class Model
{
    private Database $db;
    private FileCache $cache;

    public function __construct(?Database $db = null, ?FileCache $cache = null)
    {
        $this->db = $db ?? new Database(
            Config::get('DB_HOST'),
            Config::get('DB_NAME'),
            Config::get('DB_USER'),
            Config::get('DB_PASS')
        );
        $this->cache = $cache ?? new FileCache(3600 * 3);
    }

    private function query(string $sql, array $params = []): array
    {
        $key    = md5($sql . serialize($params));
        $cached = $this->cache->get($key);
        if ($cached !== false) {
            return $cached;
        }
        $data = $this->db->query($sql, $params);
        // An empty answer means cron has not run yet: do not keep it for hours.
        if ($data !== []) {
            $this->cache->set($key, $data);
        }
        return $data;
    }

    public function clearCache(): bool
    {
        return $this->cache->clear();
    }

    public function addWeatherRecord(array $data): void
    {
        $this->db->execute(
            "INSERT INTO weather (site_id, city_id, date, min_temp, max_temp) VALUES (?, ?, ?, ?, ?)",
            [(int)$data['site_id'], (int)$data['city_id'], $data['date'], $data['min_temp'], $data['max_temp']]
        );
    }

    public function getCityName(int $cityId): string
    {
        $rows = $this->query("SELECT name FROM city WHERE id = ?", [$cityId]);
        return $rows[0]['name'] ?? '';
    }

    public function getSite(int $siteId): array
    {
        $rows = $this->query("SELECT * FROM site WHERE id = ?", [$siteId]);
        return $rows[0] ?? [];
    }

    public function getSites(string|false $search = false): array
    {
        if ($search !== false) {
            return $this->query("SELECT * FROM site WHERE name LIKE ? AND status = 1", ["%{$search}%"]);
        }
        return $this->query("SELECT * FROM site WHERE status = 1");
    }

    public function getAllSites(): array
    {
        return $this->query("SELECT * FROM site ORDER BY status DESC, id ASC");
    }

    public function getCities(string|false $search = false): array
    {
        if ($search !== false) {
            return $this->query(
                "SELECT * FROM city WHERE name LIKE ? OR name_iso LIKE ?",
                ["%{$search}%", "%{$search}%"]
            );
        }
        return $this->query("SELECT * FROM city");
    }

    public function getCookieSiteId(): int
    {
        $default = (int) (Config::get('APP_DEFAULT_SITE') ?? 2);
        $id = (int) ($_COOKIE['site_id'] ?? $default);
        return $id > 0 ? $id : $default;
    }

    public function getCookieCityId(): int
    {
        $default = (int) (Config::get('APP_DEFAULT_CITY') ?? 3);
        $id = (int) ($_COOKIE['city_id'] ?? $default);
        return $id > 0 ? $id : $default;
    }

    public function userExists(string|int $identifier): bool
    {
        if (is_int($identifier)) {
            $rows = $this->db->query("SELECT EXISTS(SELECT 1 FROM user WHERE user_id = ?) AS yes", [$identifier]);
        } else {
            $rows = $this->db->query("SELECT EXISTS(SELECT 1 FROM user WHERE email = ?) AS yes", [$identifier]);
        }
        return (bool) ($rows[0]['yes'] ?? false);
    }

    public function addUser(array $data): void
    {
        $hash = password_hash($data['pass'], PASSWORD_BCRYPT);
        $this->db->execute(
            "INSERT INTO user (pass, email, name) VALUES (?, ?, ?)",
            [$hash, $data['email'], $data['name']]
        );
    }

    public function getUserByEmail(string $email): array
    {
        $rows = $this->db->query("SELECT * FROM user WHERE email = ?", [$email]);
        return $rows[0] ?? [];
    }

    public function getUserById(int $userId): array
    {
        $rows = $this->db->query("SELECT * FROM user WHERE user_id = ?", [$userId]);
        return $rows[0] ?? [];
    }

    public function setMessage(string $key, mixed $message): void
    {
        $_SESSION[$key] = $message;
    }

    public function getMessage(string $key): mixed
    {
        return $_SESSION[$key] ?? false;
    }

    public function unsetMessage(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public function getDataAnalyze(): array
    {
        $cityId = $this->getCookieCityId();
        $days   = isset($_GET['days']) ? (int)$_GET['days'] - 1 : 6;

        $startDate     = new \DateTime();
        $startDatePlus = (new \DateTime())->modify('+1 day');
        $endDate       = (new \DateTime())->modify("-{$days} day");

        $sql = "SELECT site_id, site.name AS name, city_id, date, DATE(date_write) AS datew,
                    AVG(min_temp) AS min, AVG(max_temp) AS max
                FROM weather
                JOIN site ON weather.site_id = site.id
                WHERE city_id = ?
                AND DATE(date) = ?
                AND date_write BETWEEN ? AND ?
                AND status = 1
                GROUP BY DATE(date_write), site_id, site.name, city_id, date
                ORDER BY site_id, DATE(date_write)";

        $data = $this->query($sql, [
            $cityId,
            $startDate->format('Y-m-d'),
            $endDate->format('Y-m-d'),
            $startDatePlus->format('Y-m-d'),
        ]);

        $rez = [];
        foreach ($data as $value) {
            $date  = \DateTime::createFromFormat('Y-m-d', $value['date']);
            $datew = \DateTime::createFromFormat('Y-m-d', $value['datew']);
            $rez[] = [
                'datew' => ($startDate->format('Y-m-d') !== $datew->format('Y-m-d'))
                    ? $datew->format('d.m.Y') : 'Сьогодні',
                'date'  => $date->format('d.m.Y'),
                'name'  => $value['name'],
                'min'   => round((float)$value['min'], 2),
                'max'   => round((float)$value['max'], 2),
            ];
        }
        $grouped = [];
        foreach ($rez as $v) {
            $grouped[$v['name']][] = $v;
        }
        return $grouped;
    }

    public function getWeatherAll(string|int $date): array
    {
        $cityId    = $this->getCookieCityId();
        $startDate = $date ? new \DateTime((string)$date) : Locale::today();
        $endDate   = (clone $startDate)->modify('+6 day');

        $sql = "SELECT site_id, site.name, city_id, date,
                    AVG(min_temp) AS min, AVG(max_temp) AS max
                FROM weather
                JOIN site ON weather.site_id = site.id
                WHERE city_id = ?
                AND DATE(date_write) = ?
                AND date BETWEEN ? AND ?
                AND status = 1
                GROUP BY site_id, date
                ORDER BY site_id, date";

        $data      = $this->query($sql, [
            $cityId,
            $startDate->format('Y-m-d'),
            $startDate->format('Y-m-d'),
            $endDate->format('Y-m-d'),
        ]);

        $cityName   = $this->getCityName($cityId);
        $sites      = $this->getSites();
        $dates     = $this->forecastDates($startDate, $data);
        $forecasts = $this->forecastTiles($dates, $this->average($dates, $data, 'min'), $this->average($dates, $data, 'max'));

        $series = []; $seriesMax = [];
        foreach ($sites as $site) {
            $t    = ['name' => $site['name'], 'color' => $site['color'], 'marker' => ['symbol' => 'square']];
            $rows = array_filter($data, fn(array $v): bool => $v['site_id'] == $site['id']);

            $series[]    = $t + ['data' => $this->average($dates, $rows, 'min')];
            $seriesMax[] = $t + ['data' => $this->average($dates, $rows, 'max')];
        }

        $avg         = ['name' => 'Середнє', 'color' => 'rgb(85, 191, 59)', 'marker' => ['symbol' => 'diamond']];
        $series[]    = $avg + ['data' => array_column($forecasts, 'min')];
        $seriesMax[] = $avg + ['data' => array_column($forecasts, 'max')];

        return [
            'categories' => array_map(fn(\DateTime $d): string => $d->format('d.m.Y'), $dates),
            'city_name'  => $cityName,
            'series'     => $series,
            'series_max' => $seriesMax,
            'forecasts'  => $forecasts,
        ];
    }

    public function getWeather(): array
    {
        $cityId    = $this->getCookieCityId();
        $siteId    = $this->getCookieSiteId();
        $startDate = Locale::today();
        $endDate   = (clone $startDate)->modify('+6 day');

        $sql = "SELECT site_id, site.name, city_id, date,
                    AVG(min_temp) AS min, AVG(max_temp) AS max
                FROM weather
                JOIN site ON weather.site_id = site.id
                WHERE city_id = ?
                AND DATE(date_write) = (
                    SELECT DATE(MAX(w2.date_write)) FROM weather w2
                    WHERE w2.city_id = ? AND w2.site_id = ?
                )
                AND site_id = ?
                AND date BETWEEN ? AND ?
                GROUP BY site_id, date
                ORDER BY site_id, date";

        $data     = $this->query($sql, [$cityId, $cityId, $siteId, $siteId, $startDate->format('Y-m-d'), $endDate->format('Y-m-d')]);
        $cityName = $this->getCityName($cityId);
        $sites    = $this->getSites();
        $updated  = $this->query(
            "SELECT UNIX_TIMESTAMP(MAX(date_write)) AS updated_at FROM weather WHERE city_id = ? AND site_id = ?",
            [$cityId, $siteId]
        )[0]['updated_at'] ?? null;

        $dates = $this->forecastDates($startDate, $data);
        $min   = $this->average($dates, $data, 'min');
        $max   = $this->average($dates, $data, 'max');

        $series = [];
        foreach ($sites as $site) {
            if ($site['id'] != $siteId) {
                continue;
            }
            $t        = ['color' => $site['color'], 'marker' => ['symbol' => 'square']];
            $series[] = ['name' => $site['name'] . ' - min'] + $t + ['data' => $min];
            $series[] = ['name' => $site['name'] . ' - max'] + $t + ['data' => $max];
        }

        $forecasts = $this->forecastTiles($dates, $min, $max);

        return [
            'categories' => array_map(fn(\DateTime $d): string => $d->format('d.m.Y'), $dates),
            'city_name'  => $cityName,
            'series'     => $series,
            'forecasts'  => $forecasts,
            'updated_at' => $updated === null ? null : (int) $updated,
        ];
    }

    /**
     * Every day from the start to the last one with data, so a day nobody
     * forecasts stays on the axis instead of shifting the next ones.
     *
     * @return list<\DateTime>
     */
    private function forecastDates(\DateTime $start, array $rows): array
    {
        $dates = [];
        if ($rows !== []) {
            $last = max(array_column($rows, 'date'));
            for ($d = clone $start; $d->format('Y-m-d') <= $last; $d = (clone $d)->modify('+1 day')) {
                $dates[] = $d;
            }
        }
        return $dates;
    }

    /**
     * @return list<float|null> average of the column per date, null where no row has that date
     */
    private function average(array $dates, array $rows, string $column): array
    {
        return array_map(function (\DateTime $d) use ($rows, $column): ?float {
            $date   = $d->format('Y-m-d');
            $values = array_column(array_filter($rows, fn(array $v): bool => $v['date'] === $date), $column);

            return $values === [] ? null : round(array_sum($values) / count($values));
        }, $dates);
    }

    private function forecastTiles(array $dates, array $min, array $max): array
    {
        return array_map(fn(\DateTime $d, ?float $lo, ?float $hi): array => [
            'day'      => Locale::day((int) $d->format('w')),
            'day_date' => $d->format('d.m'),
            'min'      => $lo,
            'max'      => $hi,
        ], $dates, $min, $max);
    }

    public function getSCities(): array
    {
        $r = [];
        foreach ($this->query("SELECT * FROM city") as $d) {
            $r[] = $d['name'];
            $r[] = $d['name_iso'];
        }
        return $r;
    }

    public function getSitesForSelect(): array
    {
        $siteId = $this->getCookieSiteId();
        return array_map(fn($d) => [
            'value'    => $d['id'],
            'selected' => $siteId == $d['id'],
            'text'     => $d['name'],
            'imageSrc' => $d['image_url'],
        ], $this->getSites());
    }
}
