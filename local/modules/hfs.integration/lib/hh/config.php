<?php
namespace Hfs\Integration\Hh;

class Config{
    public static function getFields($type = 'sd'): array
    {
        return match ($type) {

            default => [],
        };
    }
}
