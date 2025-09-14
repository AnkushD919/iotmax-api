<?php

class TimeZoneHelper {
    /**
     * Converts a date string to a specified timezone and format.
     *
     * @param string|null $dateString The date string to convert.
     * @param string $timezone The target timezone.
     * @param string $format The desired output format for the date.
     * @return string|null The converted and formatted date string, or null if the input is null.
     */
    public static function convertToTimezone(?string $dateString, string $timezone = 'UTC', string $format = 'Y-m-d H:i:s'): ?string {
        if ($dateString === null) {
            return null;
        }

        try {
            $date = new DateTime($dateString, new DateTimeZone('UTC'));
            $date->setTimezone(new DateTimeZone($timezone));
            return $date->format($format);
        } catch (Exception $e) {
            // Log the error or handle it as needed
            // For now, returning the original string or a specific error message
            return 'Invalid Date';
        }
    }
}
