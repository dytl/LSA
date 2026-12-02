<?php

declare(strict_types=1);

namespace Modules\Products\Support;

/**
 * 产品请求签名规范化。
 *
 * 签名原文（字段间以换行 \n 连接）：
 * HTTP_METHOD
 * REQUEST_PATH
 * QUERY_STRING（按键名、值升序规范化）
 * TIMESTAMP
 * NONCE
 * SHA256_HEX(REQUEST_BODY)
 */
final class RequestSignature
{
    /**
     * 规范化 Query String：解码后按 key、value 升序排序，再重新编码。
     */
    public static function canonicalQuery(?string $rawQuery): string
    {
        if ($rawQuery === null || $rawQuery === '') {
            return '';
        }

        $pairs = [];

        foreach (explode('&', $rawQuery) as $pair) {
            if ($pair === '') {
                continue;
            }

            $parts = explode('=', $pair, 2);
            $pairs[] = [rawurldecode($parts[0]), rawurldecode($parts[1] ?? '')];
        }

        usort($pairs, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return implode('&', array_map(
            static fn (array $pair): string => rawurlencode($pair[0]) . '=' . rawurlencode($pair[1]),
            $pairs,
        ));
    }

    /**
     * 构造待签名原文。
     */
    public static function canonical(
        string $method,
        string $path,
        ?string $rawQuery,
        string $timestamp,
        string $nonce,
        string $body,
    ): string {
        return implode("\n", [
            strtoupper($method),
            $path,
            self::canonicalQuery($rawQuery),
            $timestamp,
            $nonce,
            hash('sha256', $body),
        ]);
    }

    /**
     * 计算小写十六进制签名。
     */
    public static function sign(string $secret, string $canonical): string
    {
        return hash_hmac('sha256', $canonical, $secret);
    }
}
