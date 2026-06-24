<?php

declare(strict_types=1);

namespace FeloZ\HyperfHelper;

class LogFormatter
{
    /**
     * 将多个可变参数格式化为日志 context 数组
     */
    public static function format(array $items): array
    {
        $context = [];

        foreach ($items as $index => $item) {
            $context["data_{$index}"] = self::formatItem($item);
        }

        return $context;
    }

    /**
     * 根据类型格式化单个参数
     */
    public static function formatItem(mixed $item): mixed
    {
        return match (true) {
            $item instanceof \Throwable => self::formatException($item),
            $item instanceof \DateTimeInterface => $item->format('Y-m-d H:i:s'),
            $item instanceof \BackedEnum => $item->value,
            $item instanceof \UnitEnum => $item->name,
            is_object($item) => self::formatObject($item),
            is_array($item) => $item,
            is_bool($item) => $item ? 'true' : 'false',
            is_null($item) => 'null',
            default => $item,
        };
    }

    protected static function formatException(\Throwable $e): array
    {
        return [
            'class' => get_class($e),
            'message' => $e->getMessage(),
            'code' => $e->getCode(),
            'file' => $e->getFile() . ':' . $e->getLine(),
            'trace' => self::formatTrace($e, 5),
        ];
    }

    protected static function formatTrace(\Throwable $e, int $depth = 5): array
    {
        $traces = array_slice($e->getTrace(), 0, $depth);

        return array_map(function (array $frame) {
            $location = ($frame['file'] ?? 'unknown') . ':' . ($frame['line'] ?? 0);
            $call = ($frame['class'] ?? '') . ($frame['type'] ?? '') . ($frame['function'] ?? '');

            return "{$location} {$call}()";
        }, $traces);
    }

    protected static function formatObject(object $obj): array
    {
        // 优先使用对象自身的 toArray 方法
        if (method_exists($obj, 'toArray')) {
            return $obj->toArray();
        }

        return get_object_vars($obj);
    }
}
