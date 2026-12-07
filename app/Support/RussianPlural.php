<?php

namespace App\Support;

class RussianPlural
{
    /**
     * Returns properly inflected Russian word for an integer count.
     */
    public static function form(int $count, string $one, string $few, string $many): string
    {
        $abs = abs($count);
        $mod100 = $abs % 100;
        $mod10 = $abs % 10;

        if ($mod100 >= 11 && $mod100 <= 19) {
            return $many;
        }

        if ($mod10 === 1) {
            return $one;
        }

        if ($mod10 >= 2 && $mod10 <= 4) {
            return $few;
        }

        return $many;
    }

    public static function responses(int $count): string
    {
        return $count.' '.self::form($count, 'ответ', 'ответа', 'ответов');
    }

    public static function polls(int $count): string
    {
        return $count.' '.self::form($count, 'опрос', 'опроса', 'опросов');
    }

    public static function questions(int $count): string
    {
        return $count.' '.self::form($count, 'вопрос', 'вопроса', 'вопросов');
    }

    public static function seconds(int $count): string
    {
        return $count.' '.self::form($count, 'секунду', 'секунды', 'секунд');
    }
}
