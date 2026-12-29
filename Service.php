<?php

namespace TypechoPlugin\DomainTheme;

use Typecho\Common;
use Typecho\Db;
use Typecho\Plugin as TypechoPlugin;
use Typecho\Widget\Helper\Form;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * DomainTheme 核心服务层：域名解析、规则匹配、主题发现、主题独立配置读写及运行时切换。
 */
class Service
{
    public const RULES_OPTION_KEY = 'domainTheme:rules';
    public const THEME_CONFIG_PREFIX = 'domainTheme:theme:';
    public const RULE_CONFIG_PREFIX = 'domainTheme:rule:';

    /**
     * 运行时禁止被主题自定义参数覆盖的系统关键配置项
     */
    private const PROTECTED_OPTION_KEYS = [
        'theme',
        'siteUrl',
        'plugins',
        'routingTable',
        'actionTable',
        'panelTable',
        'installed',
        'secret',
        'generator',
        'charset',
        'version',
        'rewrite',
    ];

    /**
     * 获取插件全局配置（带安全默认值）
     */
    public static function getPluginSettings(): array
    {
        $defaults = [
            'enabled'            => '1',
            'trustForwardedHost' => '0',
            'syncNativeOption'   => '1',
            'clearOnDeactivate'  => '0',
        ];

        try {
            $plugin = Options::alloc()->plugin('DomainTheme');
            foreach ($defaults as $key => $val) {
                if (isset($plugin->{$key}) && $plugin->{$key} !== '') {
                    $defaults[$key] = (string) $plugin->{$key};
                }
            }
        } catch (\Throwable $e) {
            // 插件刚激活或配置尚未写入时回退默认值
        }

        return $defaults;
    }

    /**
     * 是否启用全局多域名主题切换
     */
    public static function isEnabled(): bool
    {
        return self::getPluginSettings()['enabled'] === '1';
    }

    /**
     * 读取指定 table.options 原始值
     */
    public static function getRawOption(string $name): ?string
    {
        $db = Db::get();
        $row = $db->fetchRow(
            $db->select('value')
                ->from('table.options')
                ->where('name = ? AND user = ?', $name, 0)
                ->limit(1)
        );

        if (!is_array($row) || !array_key_exists('value', $row)) {
            return null;
        }

        return (string) $row['value'];
    }

    /**
     * 写入或更新 table.options (user = 0)
     */
    public static function setRawOption(string $name, string $value): void
    {
        $db = Db::get();
        $exists = $db->fetchRow(
            $db->select('name')
                ->from('table.options')
                ->where('name = ? AND user = ?', $name, 0)
                ->limit(1)
        );

        if ($exists) {
            $db->query(
                $db->update('table.options')
                    ->rows(['value' => $value])
                    ->where('name = ? AND user = ?', $name, 0)
            );
        } else {
            $db->query(
                $db->insert('table.options')->rows([
                    'name'  => $name,
                    'user'  => 0,
                    'value' => $value,
                ])
            );
        }
    }

    /**
     * 删除 table.options 中的指定键
     */
    public static function deleteRawOption(string $name): void
    {
        $db = Db::get();
        $db->query(
            $db->delete('table.options')
                ->where('name = ? AND user = ?', $name, 0)
        );
    }

    /**
     * 反序列化 JSON 或历史 PHP serialize 格式的配置值
     */
    public static function decodeOptionValue(?string $raw): ?array
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        $trimmed = trim($raw);
        if (strpos($trimmed, 'a:') === 0 || $trimmed === 'b:0;') {
            $decoded = @unserialize($trimmed, ['allowed_classes' => false]);
            return is_array($decoded) ? $decoded : null;
        }

        $decoded = json_decode($trimmed, true);
        return is_array($decoded) ? $decoded : null;
    }

    /**
     * 序列化配置数组为 JSON
     */
    public static function encodeOptionValue(array $data): string
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $json === false ? '{}' : $json;
    }

    /**
     * 获取数据库中全局默认激活的主题名
     */
    public static function getGlobalActiveTheme(): string
    {
        $theme = self::getRawOption('theme');
        if ($theme !== null && $theme !== '') {
            return trim($theme, './');
        }

        return (string) Options::alloc()->theme;
    }

    /**
     * 规范化并校验域名格式（支持普通域名、带端口域名、IPv4、localhost、*.通配子域名）
     */
    public static function normalizeDomain(string $input): ?string
    {
        $value = trim($input);
        if ($value === '') {
            return null;
        }

        // 如果用户粘贴了带协议或路径的完整 URL，先提取主机与端口
        if (preg_match('#^https?://#i', $value)) {
            $parts = parse_url($value);
            if (!is_array($parts) || empty($parts['host'])) {
                return null;
            }
            $value = $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        } else {
            // 去除可能附带的路径或查询串
            $value = preg_replace('#[/\?\#].*$#', '', $value);
            $value = trim((string) $value);
        }

        $value = strtolower($value);
        $wildcard = false;
        if (strpos($value, '*.') === 0) {
            $wildcard = true;
            $value = substr($value, 2);
        }

        $host = $value;
        $port = null;

        if (strpos($value, ':') !== false) {
            $segments = explode(':', $value);
            if (count($segments) !== 2) {
                return null;
            }
            [$host, $portStr] = $segments;
            if (!ctype_digit($portStr)) {
                return null;
            }
            $portNum = (int) $portStr;
            if ($portNum < 1 || $portNum > 65535) {
                return null;
            }
            $port = $portNum;
        }

        $host = rtrim($host, '.');
        if ($host === '' || strlen($host) > 253) {
            return null;
        }

        // 通配符至少需要一个基础域段（如 *.example.com）
        if ($wildcard) {
            if (strpos($host, '.') === false || filter_var($host, FILTER_VALIDATE_IP)) {
                return null;
            }
        }

        // 校验主机名或 IPv4
        $isIp = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
        if (!$isIp) {
            $labels = explode('.', $host);
            foreach ($labels as $label) {
                if ($label === '' || strlen($label) > 63 || !preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/', $label)) {
                    return null;
                }
            }
        }

        $normalized = ($wildcard ? '*.' : '') . $host;
        if ($port !== null) {
            $normalized .= ':' . $port;
        }

        return $normalized;
    }

    /**
     * 获取当前请求的 Host 信息
     *
     * @return array{raw: string, host: string, port: ?int, host_with_port: string, is_secure: bool}
     */
    public static function detectCurrentHost(?bool $trustForwardedHost = null): array
    {
        if ($trustForwardedHost === null) {
            $trustForwardedHost = self::getPluginSettings()['trustForwardedHost'] === '1';
        }

        $request = Options::alloc()->request;
        $isSecure = $request->isSecure();

        $raw = '';
        if ($trustForwardedHost && !empty($_SERVER['HTTP_X_FORWARDED_HOST'])) {
            $forwarded = explode(',', (string) $_SERVER['HTTP_X_FORWARDED_HOST']);
            $raw = trim((string) $forwarded[0]);
        }

        if ($raw === '' && !empty($_SERVER['HTTP_HOST'])) {
            $raw = trim((string) $_SERVER['HTTP_HOST']);
        }

        if ($raw === '' && !empty($_SERVER['SERVER_NAME'])) {
            $raw = trim((string) $_SERVER['SERVER_NAME']);
            if (!empty($_SERVER['SERVER_PORT']) && ctype_digit((string) $_SERVER['SERVER_PORT'])) {
                $portNum = (int) $_SERVER['SERVER_PORT'];
                if (($isSecure && $portNum !== 443) || (!$isSecure && $portNum !== 80)) {
                    $raw .= ':' . $portNum;
                }
            }
        }

        // 防止 Host 注入：仅保留合法字符
        $raw = strtolower(trim($raw));
        $host = $raw;
        $port = null;

        if (strpos($raw, ':') !== false && strpos($raw, ']') === false) {
            $parts = explode(':', $raw, 2);
            $host = $parts[0];
            if (ctype_digit($parts[1])) {
                $portNum = (int) $parts[1];
                if ($portNum >= 1 && $portNum <= 65535) {
                    $port = $portNum;
                }
            }
        }

        $host = rtrim(preg_replace('/[^a-z0-9.-]/', '', $host) ?? '', '.');

        // 忽略默认端口（HTTP:80 / HTTPS:443）
        $effectivePort = $port;
        if (($isSecure && $port === 443) || (!$isSecure && $port === 80)) {
            $effectivePort = null;
        }

        $hostWithPort = $effectivePort !== null ? ($host . ':' . $effectivePort) : $host;

        return [
            'raw'            => $raw,
            'host'           => $host,
            'port'           => $effectivePort,
            'host_with_port' => $hostWithPort,
            'is_secure'      => $isSecure,
        ];
    }

    /**
     * 获取所有域名映射规则
     */
    public static function getRules(): array
    {
        $decoded = self::decodeOptionValue(self::getRawOption(self::RULES_OPTION_KEY));
        if (!is_array($decoded)) {
            return [];
        }

        $rules = [];
        foreach ($decoded as $item) {
            if (!is_array($item) || empty($item['id']) || empty($item['domain']) || empty($item['theme'])) {
                continue;
            }
            $rules[] = [
                'id'               => (string) $item['id'],
                'domain'           => (string) $item['domain'],
                'theme'            => trim((string) $item['theme'], './'),
                'enabled'          => !isset($item['enabled']) || (bool) $item['enabled'],
                'dynamic_site_url' => !isset($item['dynamic_site_url']) || (bool) $item['dynamic_site_url'],
                'site_title'       => isset($item['site_title']) ? (string) $item['site_title'] : '',
                'site_description' => isset($item['site_description']) ? (string) $item['site_description'] : '',
                'site_keywords'    => isset($item['site_keywords']) ? (string) $item['site_keywords'] : '',
                'note'             => isset($item['note']) ? (string) $item['note'] : '',
                'updated_at'       => isset($item['updated_at']) ? (int) $item['updated_at'] : 0,
            ];
        }

        return $rules;
    }

    /**
     * 保存全部规则
     */
    public static function saveRules(array $rules): void
    {
        self::setRawOption(self::RULES_OPTION_KEY, self::encodeOptionValue(array_values($rules)));
    }

    /**
     * 按 ID 查找单条规则
     */
    public static function getRuleById(string $id): ?array
    {
        foreach (self::getRules() as $rule) {
            if ($rule['id'] === $id) {
                return $rule;
            }
        }
        return null;
    }

    /**
     * 新增或更新单条规则
     *
     * @return array{ok: bool, error?: string, rule?: array}
     */
    public static function upsertRule(array $input): array
    {
        $domain = self::normalizeDomain((string) ($input['domain'] ?? ''));
        if ($domain === null) {
            return ['ok' => false, 'error' => '域名格式不正确，例如：blog.example.com、*.example.com 或 localhost:8080'];
        }

        $theme = trim((string) ($input['theme'] ?? ''), './');
        if ($theme === '' || !self::themeExists($theme)) {
            return ['ok' => false, 'error' => '所选主题不存在，请检查主题目录。'];
        }

        $id = trim((string) ($input['id'] ?? ''));
        $rules = self::getRules();

        // 防止重复域名
        foreach ($rules as $existing) {
            if ($existing['domain'] === $domain && $existing['id'] !== $id) {
                return ['ok' => false, 'error' => '域名 ' . $domain . ' 已经存在映射规则，请直接编辑现有规则。'];
            }
        }

        $isNew = ($id === '');
        if ($isNew) {
            $id = 'r_' . bin2hex(random_bytes(6));
        }

        $rule = [
            'id'               => $id,
            'domain'           => $domain,
            'theme'            => $theme,
            'enabled'          => !empty($input['enabled']),
            'dynamic_site_url' => !empty($input['dynamic_site_url']),
            'site_title'       => trim((string) ($input['site_title'] ?? '')),
            'site_description' => trim((string) ($input['site_description'] ?? '')),
            'site_keywords'    => trim((string) ($input['site_keywords'] ?? '')),
            'note'             => trim((string) ($input['note'] ?? '')),
            'updated_at'       => time(),
        ];

        $replaced = false;
        $oldTheme = null;
        foreach ($rules as $index => $existing) {
            if ($existing['id'] === $id) {
                $oldTheme = $existing['theme'];
                $rules[$index] = $rule;
                $replaced = true;
                break;
            }
        }

        if (!$replaced) {
            $rules[] = $rule;
        } elseif ($oldTheme !== null && $oldTheme !== $theme) {
            // 如果规则更换了目标主题，自动清理旧主题的按规则独立配置，避免字段错乱
            self::resetRuleThemeConfig($id);
        }

        self::saveRules($rules);

        return ['ok' => true, 'rule' => $rule];
    }

    /**
     * 删除规则（同时清理该规则的独立覆盖配置）
     */
    public static function deleteRule(string $id): bool
    {
        $rules = self::getRules();
        $found = false;
        $remaining = [];
        foreach ($rules as $rule) {
            if ($rule['id'] === $id) {
                $found = true;
                continue;
            }
            $remaining[] = $rule;
        }

        if ($found) {
            self::saveRules($remaining);
            self::resetRuleThemeConfig($id);
        }

        return $found;
    }

    /**
     * 切换单条规则启用/禁用状态
     */
    public static function toggleRule(string $id): ?array
    {
        $rules = self::getRules();
        foreach ($rules as $index => $rule) {
            if ($rule['id'] === $id) {
                $rules[$index]['enabled'] = !$rule['enabled'];
                $rules[$index]['updated_at'] = time();
                self::saveRules($rules);
                return $rules[$index];
            }
        }
        return null;
    }

    /**
     * 根据当前 Host 匹配最优启用规则
     * 优先级：1. 精确 host:port -> 2. 精确 host -> 3. 通配 *.domain（后缀最长优先）
     */
    public static function matchRule(array $hostInfo, ?array $rules = null): ?array
    {
        $host = $hostInfo['host'] ?? '';
        $hostWithPort = $hostInfo['host_with_port'] ?? $host;

        if ($host === '') {
            return null;
        }

        $rules = $rules ?? self::getRules();
        $exactPortMatch = null;
        $exactHostMatch = null;
        $wildcardMatches = [];

        foreach ($rules as $rule) {
            if (empty($rule['enabled'])) {
                continue;
            }

            $pattern = strtolower((string) $rule['domain']);
            if ($pattern === '') {
                continue;
            }

            // 1. 精确匹配 host:port（仅当规则带端口或当前访问带非默认端口时）
            if ($pattern === $hostWithPort && strpos($pattern, ':') !== false) {
                $exactPortMatch = $rule;
                break;
            }

            // 2. 精确匹配 host（规则未指定端口）
            if ($pattern === $host) {
                $exactHostMatch = $rule;
                continue;
            }

            // 3. 通配符匹配 *.parent.tld 或 *.parent.tld:port
            if (strpos($pattern, '*.') === 0) {
                $suffixPattern = substr($pattern, 2);
                $patternHost = $suffixPattern;
                $patternPort = null;

                if (strpos($suffixPattern, ':') !== false) {
                    [$patternHost, $portStr] = explode(':', $suffixPattern, 2);
                    $patternPort = (int) $portStr;
                }

                if ($patternPort !== null && ($hostInfo['port'] ?? null) !== $patternPort) {
                    continue;
                }

                $dotSuffix = '.' . $patternHost;
                if (
                    strlen($host) > strlen($dotSuffix)
                    && substr($host, -strlen($dotSuffix)) === $dotSuffix
                ) {
                    $wildcardMatches[] = [
                        'priority' => ($patternPort !== null ? 10000 : 0) + strlen($patternHost),
                        'rule'     => $rule,
                    ];
                }
            }
        }

        if ($exactPortMatch !== null) {
            return $exactPortMatch;
        }

        if ($exactHostMatch !== null) {
            return $exactHostMatch;
        }

        if (!empty($wildcardMatches)) {
            usort($wildcardMatches, function (array $a, array $b): int {
                return $b['priority'] <=> $a['priority'];
            });
            return $wildcardMatches[0]['rule'];
        }

        return null;
    }

    /**
     * 检查主题目录是否合法存在
     */
    public static function themeExists(string $theme): bool
    {
        $theme = trim($theme, './');
        if ($theme === '' || preg_match('#[/\\\\]#', $theme) || strpos($theme, '..') !== false) {
            return false;
        }

        $dir = __TYPECHO_ROOT_DIR__ . __TYPECHO_THEME_DIR__ . '/' . $theme;
        return is_dir($dir) && file_exists($dir . '/index.php');
    }

    /**
     * 通过 PHP Tokenizer 静态检测主题的 functions.php 是否定义了 themeConfig 函数
     * 避免在同一请求中 require_once 多个主题导致函数重定义致命错误
     */
    public static function themeHasConfig(string $theme): bool
    {
        if (!self::themeExists($theme)) {
            return false;
        }

        $functionsFile = __TYPECHO_ROOT_DIR__ . __TYPECHO_THEME_DIR__ . '/' . $theme . '/functions.php';
        if (!is_readable($functionsFile)) {
            return false;
        }

        $code = @file_get_contents($functionsFile);
        if (!is_string($code) || stripos($code, 'themeConfig') === false) {
            return false;
        }

        if (!function_exists('token_get_all')) {
            return (bool) preg_match('/\bfunction\s+themeConfig\s*\(/i', $code);
        }

        $tokens = @token_get_all($code);
        if (!is_array($tokens)) {
            return (bool) preg_match('/\bfunction\s+themeConfig\s*\(/i', $code);
        }

        $count = count($tokens);
        $braceDepth = 0;
        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            if ($token === '{') {
                $braceDepth++;
                continue;
            }
            if ($token === '}') {
                $braceDepth = max(0, $braceDepth - 1);
                continue;
            }
            if (is_array($token) && ($token[0] === T_CURLY_OPEN || $token[0] === T_DOLLAR_OPEN_CURLY_BRACES)) {
                $braceDepth++;
                continue;
            }

            if ($braceDepth === 0 && is_array($token) && $token[0] === T_FUNCTION) {
                for ($j = $i + 1; $j < $count; $j++) {
                    $next = $tokens[$j];
                    if (is_array($next) && ($next[0] === T_WHITESPACE || $next[0] === T_COMMENT || $next[0] === T_DOC_COMMENT)) {
                        continue;
                    }
                    if ($next === '&') {
                        continue;
                    }
                    if (is_array($next) && $next[0] === T_STRING && strcasecmp($next[1], 'themeConfig') === 0) {
                        return true;
                    }
                    break;
                }
            }
        }

        return false;
    }

    /**
     * 列出全部已安装主题及其配置状态与绑定的域名
     */
    public static function listThemes(): array
    {
        $options = Options::alloc();
        $activeTheme = self::getGlobalActiveTheme();
        $rules = self::getRules();

        $rulesByTheme = [];
        foreach ($rules as $rule) {
            $rulesByTheme[$rule['theme']][] = $rule;
        }

        $themeDirs = glob(__TYPECHO_ROOT_DIR__ . __TYPECHO_THEME_DIR__ . '/*', GLOB_ONLYDIR) ?: [];
        $themes = [];

        foreach ($themeDirs as $dir) {
            $indexFile = $dir . '/index.php';
            if (!file_exists($indexFile)) {
                continue;
            }

            $slug = basename($dir);
            $info = TypechoPlugin::parseInfo($indexFile);

            $screen = array_filter(glob($dir . '/*') ?: [], function (string $path): bool {
                return (bool) preg_match('/screenshot\.(jpg|png|gif|bmp|jpeg|webp|avif)$/i', $path);
            });

            if (!empty($screen)) {
                $screenUrl = $options->themeUrl(basename(current($screen)), $slug);
            } else {
                $screenUrl = Common::url('noscreen.png', $options->adminStaticUrl('img', null, true));
            }

            $pluginSaved = self::decodeOptionValue(self::getRawOption(self::THEME_CONFIG_PREFIX . $slug));
            $nativeSaved = self::decodeOptionValue(self::getRawOption('theme:' . $slug));

            $themes[] = [
                'slug'          => $slug,
                'title'         => !empty($info['title']) ? (string) $info['title'] : $slug,
                'version'       => (string) ($info['version'] ?? ''),
                'author'        => (string) ($info['author'] ?? ''),
                'description'   => (string) ($info['description'] ?? ''),
                'screen'        => $screenUrl,
                'is_active'     => ($slug === $activeTheme),
                'has_config'    => self::themeHasConfig($slug),
                'has_saved'     => is_array($pluginSaved) || is_array($nativeSaved),
                'saved_count'   => is_array($pluginSaved)
                    ? count($pluginSaved)
                    : (is_array($nativeSaved) ? count($nativeSaved) : 0),
                'bound_rules'   => $rulesByTheme[$slug] ?? [],
            ];
        }

        usort($themes, function (array $a, array $b): int {
            if ($a['is_active'] !== $b['is_active']) {
                return $a['is_active'] ? -1 : 1;
            }
            $aBound = count($a['bound_rules']);
            $bBound = count($b['bound_rules']);
            if ($aBound !== $bBound) {
                return $bBound <=> $aBound;
            }
            return strcasecmp($a['slug'], $b['slug']);
        });

        return $themes;
    }

    /**
     * 读取指定主题的通用配置（不含按域名独立覆盖）
     */
    public static function getStoredThemeConfig(string $theme): array
    {
        $theme = trim($theme, './');
        $activeTheme = self::getGlobalActiveTheme();
        $pluginConfig = self::decodeOptionValue(self::getRawOption(self::THEME_CONFIG_PREFIX . $theme));
        $nativeConfig = self::decodeOptionValue(self::getRawOption('theme:' . $theme));

        // 如果是全局默认激活主题，且原生配置存在，优先读取原生配置以确保与“外观->设置外观”同步
        if ($theme === $activeTheme && is_array($nativeConfig)) {
            return $nativeConfig;
        }

        if (is_array($pluginConfig)) {
            return $pluginConfig;
        }

        if (is_array($nativeConfig)) {
            return $nativeConfig;
        }

        return [];
    }

    /**
     * 读取某条域名规则的独立主题覆盖配置（未设置则返回 null）
     */
    public static function getRuleThemeConfig(string $ruleId): ?array
    {
        return self::decodeOptionValue(self::getRawOption(self::RULE_CONFIG_PREFIX . $ruleId));
    }

    /**
     * 某条规则是否存在独立主题覆盖配置
     */
    public static function hasRuleThemeConfig(string $ruleId): bool
    {
        return self::getRuleThemeConfig($ruleId) !== null;
    }

    /**
     * 获取运行时最终生效的主题配置（规则独立配置优先，否则回退主题通用配置）
     */
    public static function getEffectiveThemeConfig(string $theme, ?string $ruleId = null): array
    {
        if ($ruleId !== null && $ruleId !== '') {
            $ruleConfig = self::getRuleThemeConfig($ruleId);
            if (is_array($ruleConfig)) {
                return $ruleConfig;
            }
        }

        return self::getStoredThemeConfig($theme);
    }

    /**
     * 保存主题通用配置（同时可选同步至 Typecho 原生 theme:<name>）
     */
    public static function saveThemeConfig(string $theme, array $settings, ?bool $syncNative = null): void
    {
        $theme = trim($theme, './');
        $encoded = self::encodeOptionValue($settings);
        self::setRawOption(self::THEME_CONFIG_PREFIX . $theme, $encoded);

        if ($syncNative === null) {
            $syncNative = self::getPluginSettings()['syncNativeOption'] === '1';
        }

        if ($syncNative || $theme === self::getGlobalActiveTheme()) {
            self::setRawOption('theme:' . $theme, $encoded);
        }
    }

    /**
     * 重置主题通用配置
     */
    public static function resetThemeConfig(string $theme): void
    {
        $theme = trim($theme, './');
        self::deleteRawOption(self::THEME_CONFIG_PREFIX . $theme);

        // 非当前激活主题同时清理残留的原生配置项
        if ($theme !== self::getGlobalActiveTheme()) {
            self::deleteRawOption('theme:' . $theme);
        }
    }

    /**
     * 保存单条域名规则的独立主题配置
     */
    public static function saveRuleThemeConfig(string $ruleId, array $settings): void
    {
        self::setRawOption(self::RULE_CONFIG_PREFIX . $ruleId, self::encodeOptionValue($settings));
    }

    /**
     * 删除单条域名规则的独立主题配置（恢复继承主题通用配置）
     */
    public static function resetRuleThemeConfig(string $ruleId): void
    {
        self::deleteRawOption(self::RULE_CONFIG_PREFIX . $ruleId);
    }

    /**
     * 为尚未保存过任何配置的主题初始化其 themeConfig($form) 默认值
     * 仅在单主题上下文（如新增域名规则）调用，防止在单次请求中载入多个主题的 functions.php
     */
    public static function ensureThemeDefaults(string $theme): void
    {
        $theme = trim($theme, './');
        if (!self::themeExists($theme)) {
            return;
        }

        if (
            self::getRawOption(self::THEME_CONFIG_PREFIX . $theme) !== null
            || self::getRawOption('theme:' . $theme) !== null
        ) {
            return;
        }

        if (!self::themeHasConfig($theme) || function_exists('themeConfig')) {
            return;
        }

        $options = Options::alloc();
        $prevTheme = $options->theme;
        $prevThemeUrl = $options->themeUrl;

        try {
            $options->missingTheme = null;
            $options->theme = $theme;
            $options->themeUrl = $options->themeUrl(null, $theme);

            $configFile = $options->themeFile($theme, 'functions.php');
            ob_start();
            require_once $configFile;
            if (function_exists('themeConfig')) {
                $form = new Form();
                themeConfig($form);
                $defaults = $form->getValues();
                if (is_array($defaults) && !empty($defaults)) {
                    self::saveThemeConfig($theme, $defaults);
                }
            }
            ob_end_clean();
        } catch (\Throwable $e) {
            if (ob_get_level() > 0) {
                ob_end_clean();
            }
        } finally {
            $options->theme = $prevTheme;
            $options->themeUrl = $prevThemeUrl;
        }
    }

    /**
     * 构造当前访问域名对应的动态站点根地址（保留可能的子目录安装路径）
     */
    public static function buildCurrentSiteUrl(Options $options, array $hostInfo): string
    {
        $scheme = !empty($hostInfo['is_secure']) ? 'https' : 'http';
        $authority = $hostInfo['host_with_port'] !== '' ? $hostInfo['host_with_port'] : $hostInfo['host'];

        $rootPath = '';
        $rootUrl = (string) $options->rootUrl;
        if ($rootUrl !== '') {
            $parsedPath = parse_url($rootUrl, PHP_URL_PATH);
            if (is_string($parsedPath)) {
                $rootPath = rtrim($parsedPath, '/');
            }
        }

        return $scheme . '://' . $authority . $rootPath;
    }

    /**
     * 在 index.php:begin 阶段将命中的域名规则应用到全局 Options 实例
     */
    public static function applyRuleToOptions(array $rule, array $hostInfo): bool
    {
        $targetTheme = trim((string) ($rule['theme'] ?? ''), './');
        if (!self::themeExists($targetTheme)) {
            return false;
        }

        $options = Options::alloc();
        $db = Db::get();

        // 读取纯净的基础系统选项，避免默认激活主题的 theme:<default> 键值泄漏到目标主题
        $rows = $db->fetchAll(
            $db->select()
                ->from('table.options')
                ->where('user = ?', 0)
        );

        if (empty($rows)) {
            return false;
        }

        $baseOptions = array_column($rows, 'value', 'name');
        $themeSettings = self::getEffectiveThemeConfig($targetTheme, $rule['id'] ?? null);

        // 将目标主题的自定义设置合并进全局选项，保护系统核心键不被覆盖
        foreach ($themeSettings as $key => $val) {
            if (in_array((string) $key, self::PROTECTED_OPTION_KEYS, true)) {
                continue;
            }
            $baseOptions[$key] = $val;
        }

        $baseOptions['theme'] = $targetTheme;
        $baseOptions['theme:' . $targetTheme] = self::encodeOptionValue($themeSettings);

        // 如果全局首页配置了 file:xxx.php 且目标主题无此模板，安全回退为 recent
        if (
            !empty($baseOptions['frontPage'])
            && strpos((string) $baseOptions['frontPage'], 'file:') === 0
        ) {
            $frontFile = substr((string) $baseOptions['frontPage'], 5);
            if (!file_exists($options->themeFile($targetTheme, $frontFile))) {
                $baseOptions['frontPage'] = 'recent';
            }
        }

        // 可选按域名覆盖站点标题 / 描述 / 关键词
        if (!empty($rule['site_title'])) {
            $baseOptions['title'] = (string) $rule['site_title'];
        }
        if (!empty($rule['site_description'])) {
            $baseOptions['description'] = (string) $rule['site_description'];
        }
        if (!empty($rule['site_keywords'])) {
            $baseOptions['keywords'] = (string) $rule['site_keywords'];
        }

        // 动态跟随当前访问域名，保证资源 URL、主题 URL、站内链接停留在当前域名
        $dynamicSiteUrl = null;
        if (!empty($rule['dynamic_site_url']) && !empty($hostInfo['host'])) {
            $dynamicSiteUrl = self::buildCurrentSiteUrl($options, $hostInfo);
            $baseOptions['siteUrl'] = $dynamicSiteUrl;
        }

        // 用全新的选项数组覆盖 Options 当前行并自动清除已缓存的 #xxx 派生属性
        $options->push($baseOptions);

        // 显式写入关键派生属性（兼容 config.inc.php 定义了 __TYPECHO_SITE_URL__ 的场景）
        if ($dynamicSiteUrl !== null) {
            $normalizedSiteUrl = Common::url(null, $dynamicSiteUrl);
            $options->originalSiteUrl = $dynamicSiteUrl;
            $options->siteUrl = $normalizedSiteUrl;
            $options->siteDomain = parse_url($normalizedSiteUrl, PHP_URL_HOST) ?: $hostInfo['host'];
            $options->rootUrl = $dynamicSiteUrl;
        }

        $options->missingTheme = null;
        $options->theme = $targetTheme;
        $options->themeUrl = $options->themeUrl(null, $targetTheme);

        return true;
    }

    /**
     * 清理插件所有存储在 table.options 中的数据
     */
    public static function purgeAllData(): void
    {
        $db = Db::get();
        $db->query(
            $db->delete('table.options')
                ->where('user = ? AND (name = ? OR name LIKE ? OR name LIKE ?)', 0, self::RULES_OPTION_KEY, self::THEME_CONFIG_PREFIX . '%', self::RULE_CONFIG_PREFIX . '%')
        );
    }

    /**
     * HTML 安全转义快捷方法
     */
    public static function e($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
