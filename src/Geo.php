<?php

declare(strict_types=1);

namespace Softproidea\PhpHelpers;

/**
 * Geographic helpers. Points are accepted as ['lat' => .., 'lng' => ..],
 * ['latitude' => .., 'longitude' => ..] or [lat, lng].
 */
final class Geo
{
    public const EARTH_RADIUS_METRES = 6371000.0;

    public static function isValidCoordinate(mixed $latitude, mixed $longitude): bool
    {
        if (!is_numeric($latitude) || !is_numeric($longitude)) {
            return false;
        }

        $lat = (float) $latitude;
        $lng = (float) $longitude;

        return is_finite($lat) && is_finite($lng) && $lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180;
    }

    /**
     * Parse "6.9271,79.8612" into [6.9271, 79.8612], or null when invalid.
     *
     * @return array{0:float, 1:float}|null
     */
    public static function parse(mixed $value): ?array
    {
        if (is_string($value)) {
            $parts = explode(',', $value);
            $value = count($parts) === 2 ? [trim($parts[0]), trim($parts[1])] : null;
        }

        if (!is_array($value)) {
            return null;
        }

        $lat = $value['lat'] ?? $value['latitude'] ?? $value[0] ?? null;
        $lng = $value['lng'] ?? $value['lon'] ?? $value['longitude'] ?? $value[1] ?? null;

        return self::isValidCoordinate($lat, $lng) ? [(float) $lat, (float) $lng] : null;
    }

    /**
     * Great-circle distance in metres (haversine).
     */
    public static function distanceMetres(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $phi1 = deg2rad($lat1);
        $phi2 = deg2rad($lat2);
        $dPhi = $phi2 - $phi1;
        $dLambda = deg2rad($lng2 - $lng1);

        $a = sin($dPhi / 2) ** 2 + cos($phi1) * cos($phi2) * sin($dLambda / 2) ** 2;
        $a = max(0.0, min(1.0, $a));

        return self::EARTH_RADIUS_METRES * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    public static function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        return self::distanceMetres($lat1, $lng1, $lat2, $lng2) / 1000;
    }

    public static function isWithinRadius(float $lat, float $lng, float $centerLat, float $centerLng, float $radiusMetres): bool
    {
        return self::distanceMetres($lat, $lng, $centerLat, $centerLng) <= $radiusMetres;
    }

    /**
     * Ray-casting point-in-polygon test. The polygon may be open or closed (first point repeated at the end)
     * and needs at least three distinct points. Points exactly on an edge may fall either way.
     *
     * @param array<int, mixed>|string $polygon list of points, or the same list as a JSON string
     */
    public static function isInsidePolygon(float $lat, float $lng, array|string $polygon): bool
    {
        $points = self::normalizePolygon($polygon);
        $count = count($points);

        if ($count < 3) {
            return false;
        }

        $inside = false;
        for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
            [$yi, $xi] = $points[$i];
            [$yj, $xj] = $points[$j];

            if (($yi > $lat) !== ($yj > $lat)) {
                $intersection = (($xj - $xi) * ($lat - $yi) / ($yj - $yi)) + $xi;
                if ($lng < $intersection) {
                    $inside = !$inside;
                }
            }
        }

        return $inside;
    }

    /**
     * Initial compass bearing from point 1 to point 2, in degrees (0 to 360, 0 = north).
     */
    public static function bearing(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $phi1 = deg2rad($lat1);
        $phi2 = deg2rad($lat2);
        $dLambda = deg2rad($lng2 - $lng1);

        $y = sin($dLambda) * cos($phi2);
        $x = cos($phi1) * sin($phi2) - sin($phi1) * cos($phi2) * cos($dLambda);

        return fmod(rad2deg(atan2($y, $x)) + 360, 360);
    }

    /**
     * The point reached by travelling $distanceMetres from the start along $bearingDegrees.
     *
     * @return array{lat:float, lng:float}
     */
    public static function destination(float $lat, float $lng, float $bearingDegrees, float $distanceMetres): array
    {
        $delta = $distanceMetres / self::EARTH_RADIUS_METRES;
        $theta = deg2rad($bearingDegrees);
        $phi1 = deg2rad($lat);
        $lambda1 = deg2rad($lng);

        $phi2 = asin(sin($phi1) * cos($delta) + cos($phi1) * sin($delta) * cos($theta));
        $lambda2 = $lambda1 + atan2(sin($theta) * sin($delta) * cos($phi1), cos($delta) - sin($phi1) * sin($phi2));

        return ['lat' => rad2deg($phi2), 'lng' => fmod(rad2deg($lambda2) + 540, 360) - 180];
    }

    /**
     * Smallest box containing all points, or null for no valid points.
     *
     * @param array<int, mixed> $points
     * @return array{minLat:float, minLng:float, maxLat:float, maxLng:float}|null
     */
    public static function boundingBox(array $points): ?array
    {
        $valid = self::normalizePolygon($points, false);
        if ($valid === []) {
            return null;
        }

        $lats = array_column($valid, 0);
        $lngs = array_column($valid, 1);

        return ['minLat' => min($lats), 'minLng' => min($lngs), 'maxLat' => max($lats), 'maxLng' => max($lngs)];
    }

    /**
     * Arithmetic centre of the points (fine for city-sized areas), or null for no valid points.
     *
     * @param array<int, mixed> $points
     * @return array{lat:float, lng:float}|null
     */
    public static function centroid(array $points): ?array
    {
        $valid = self::normalizePolygon($points, false);
        if ($valid === []) {
            return null;
        }

        return [
            'lat' => array_sum(array_column($valid, 0)) / count($valid),
            'lng' => array_sum(array_column($valid, 1)) / count($valid),
        ];
    }

    /**
     * Total length of a path in metres.
     *
     * @param array<int, mixed> $points
     */
    public static function pathLengthMetres(array $points): float
    {
        $valid = self::normalizePolygon($points, false);
        $total = 0.0;

        for ($i = 1, $n = count($valid); $i < $n; $i++) {
            $total += self::distanceMetres($valid[$i - 1][0], $valid[$i - 1][1], $valid[$i][0], $valid[$i][1]);
        }

        return $total;
    }

    /**
     * Accepts a JSON string or array and returns [[lat, lng], ...]. Invalid points are dropped.
     * With $dropClosing, a repeated first point at the end is removed.
     *
     * @return array<int, array{0:float, 1:float}>
     */
    private static function normalizePolygon(mixed $points, bool $dropClosing = true): array
    {
        if (is_string($points)) {
            $points = json_decode($points, true);
        }

        if (!is_array($points)) {
            return [];
        }

        $result = [];
        foreach ($points as $point) {
            $parsed = self::parse($point);
            if ($parsed !== null) {
                $result[] = $parsed;
            }
        }

        if ($dropClosing && count($result) > 1 && $result[0] === $result[count($result) - 1]) {
            array_pop($result);
        }

        return $result;
    }
}
