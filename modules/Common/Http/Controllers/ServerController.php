<?php

declare(strict_types=1);

namespace Modules\Common\Http\Controllers;

use Catch\CatchAdmin;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * @group 公共模块
 *
 * @subgroup 服务器信息
 *
 * @subgroupDescription CatchAdmin 后台服务器信息
 */
class ServerController
{
    /**
     * 服务器信息
     *
     * 说明：CatchAdmin 原实现会递归统计 vendor/web 目录体积，
     * 在 Windows 本地环境会扫描数万个文件并触发 30 秒执行超时，
     * 导致后台首页请求超时。这里改为只采集轻量信息，目录体积不再实时统计。
     *
     * @responseField os string 操作系统
     * @responseField php string PHP版本
     * @responseField laravel string Laravel版本
     * @responseField catchadmin string CatchAdmin版本
     * @responseField host string 域名
     * @responseField mysql string MySQL版本
     * @responseField memory_limit string 内存限制
     * @responseField max_execution_time string 最大执行时间
     * @responseField upload_max_filesize string 上传文件大小
     */
    public function info(): array
    {
        return Cache::adminRemember('server_info', 7 * 3600 * 24, function (): array {
            $dbVersion = DB::selectOne('select version() as version');

            return [
                'server' => [
                    'host' => request()->host(),
                    'version' => PHP_VERSION,
                    'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? PHP_SAPI,
                    'server_os' => PHP_OS_FAMILY,
                    'database' => (string) ($dbVersion->version ?? ''),
                    'memory_limit' => (string) ini_get('memory_limit'),
                    'max_execution_time' => ini_get('max_execution_time') . '/S',
                    'upload_max_filesize' => (string) ini_get('upload_max_filesize'),
                    'database_connection_name' => (string) config('database.default'),
                    'ssl_installed' => ! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
                    'openssl' => extension_loaded('openssl'),
                    'pdo' => extension_loaded('pdo'),
                    'mbstring' => extension_loaded('mbstring'),
                    'tokenizer' => extension_loaded('tokenizer'),
                    'xml' => extension_loaded('xml'),
                ],
                'laravel' => [
                    'version' => app()->version(),
                    'catchadmin' => CatchAdmin::version(),
                    'timezone' => (string) config('app.timezone'),
                    'debug_mode' => (bool) config('app.debug'),
                    'cache_driver' => (string) config('cache.default'),
                    'session_driver' => (string) config('session.driver'),
                    'storage_dir_writable' => is_writable(base_path('storage')),
                    'cache_dir_writable' => is_writable(base_path('bootstrap/cache')),
                    // 不在请求内递归统计目录体积，避免 Windows 下长时间阻塞。
                    'app_size' => '未统计',
                    'vendor_size' => '未统计',
                    'web_size' => '未统计',
                ],
                'packages' => $this->packages(),
            ];
        });
    }

    /**
     * @return array<string, string>
     */
    private function packages(): array
    {
        $composer = json_decode((string) file_get_contents(base_path('composer.json')), true);

        return is_array($composer) && isset($composer['require']) && is_array($composer['require'])
            ? $composer['require']
            : [];
    }
}
