<?php

namespace TypechoPlugin\DomainTheme;

use Typecho\Common;
use Typecho\Plugin as TypechoPlugin;
use Typecho\Plugin\PluginInterface;
use Typecho\Widget\Helper\Form;
use Typecho\Widget\Helper\Form\Element\Radio;
use Typecho\Widget\Helper\Layout;
use Utils\Helper;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 多域名多主题：不同的域名指向不同的主题模板，每个主题（及每条域名规则）均可独立自定义设置。
 *
 * @package DomainTheme
 * @author jkjoy
 * @version 1.0.0
 * @link https://github.com/jkjoy/DomainTheme
 * @since 1.2.0
 */
class Plugin implements PluginInterface
{
    public const PANEL_PATH = 'DomainTheme/panel.php';
    public const ACTION_NAME = 'domain-theme';

    /**
     * 激活插件
     */
    public static function activate()
    {
        TypechoPlugin::factory('index.php')->begin = [__CLASS__, 'applyDomainTheme'];
        Helper::addAction(self::ACTION_NAME, Action::class);
        Helper::removePanel(1, self::PANEL_PATH);
        Helper::addPanel(1, self::PANEL_PATH, _t('多域名主题'), _t('多域名主题映射与主题独立设置'), 'administrator');

        return _t('多域名主题插件已启用，请前往「控制台 → 多域名主题」配置域名规则和各主题自定义设置。');
    }

    /**
     * 停用插件
     */
    public static function deactivate()
    {
        $settings = Service::getPluginSettings();

        Helper::removeAction(self::ACTION_NAME);
        Helper::removePanel(1, self::PANEL_PATH);

        if ($settings['clearOnDeactivate'] === '1') {
            Service::purgeAllData();
            return _t('多域名主题插件已停用，并已清理全部域名映射规则和自定义主题配置。');
        }

        return _t('多域名主题插件已停用，域名映射规则与主题独立配置已保留。');
    }

    /**
     * 插件全局配置面板
     */
    public static function config(Form $form)
    {
        $panelUrl = Common::url('extending.php?panel=' . urlencode(self::PANEL_PATH), Options::alloc()->adminUrl);
        $rulesCount = count(Service::getRules());
        $themesCount = count(Service::listThemes());

        $banner = new Layout('div', ['class' => 'domain-theme-config-banner']);
        $banner->html(
            '<div style="background:#f6f7f9;border:1px solid #d9dee3;border-radius:4px;padding:16px 20px;margin-bottom:20px;">'
            . '<h3 style="margin:0 0 8px;font-size:15px;">多域名主题管理中心</h3>'
            . '<p style="margin:0 0 12px;color:#555;line-height:1.6;">'
            . '当前已检测到 <strong>' . (int) $themesCount . '</strong> 套主题，已配置 <strong>' . (int) $rulesCount . '</strong> 条域名映射规则。'
            . '请在专用管理面板中绑定域名、为每个主题单独自定义设置，或为同主题不同域名配置独立覆写。'
            . '</p>'
            . '<a class="btn primary" href="' . Service::e($panelUrl) . '">进入多域名主题管理面板 →</a>'
            . '</div>'
        );
        $form->addItem($banner);

        $enabled = new Radio(
            'enabled',
            ['1' => _t('开启'), '0' => _t('关闭')],
            '1',
            _t('启用多域名主题切换'),
            _t('关闭后将暂停前台按域名切换主题，但不删除已保存的域名规则和各主题自定义设置。')
        );
        $form->addInput($enabled);

        $trustForwardedHost = new Radio(
            'trustForwardedHost',
            ['0' => _t('关闭（推荐）'), '1' => _t('开启')],
            '0',
            _t('信任 X-Forwarded-Host 请求头'),
            _t('仅在 Nginx / CDN 等反向代理透传真实访问域名且已过滤伪造头时开启；普通部署请保持关闭。')
        );
        $form->addInput($trustForwardedHost);

        $syncNativeOption = new Radio(
            'syncNativeOption',
            ['1' => _t('开启（推荐）'), '0' => _t('关闭')],
            '1',
            _t('同步保存至 Typecho 原生主题配置项'),
            _t('在管理面板保存主题通用设置时，同时同步写入 table.options 中的 theme:主题名，兼容直接读取原生配置项的第三方主题。')
        );
        $form->addInput($syncNativeOption);

        $clearOnDeactivate = new Radio(
            'clearOnDeactivate',
            ['0' => _t('保留数据（推荐）'), '1' => _t('清理全部数据')],
            '0',
            _t('停用插件时的数据处理'),
            _t('默认保留域名映射规则和各主题独立配置，方便后续重新启用。')
        );
        $form->addInput($clearOnDeactivate);
    }

    /**
     * 个人用户配置面板
     */
    public static function personalConfig(Form $form)
    {
    }

    /**
     * 前台入口钩子（index.php:begin）：根据当前访问域名切换主题与对应主题配置
     */
    public static function applyDomainTheme(): void
    {
        if (defined('__TYPECHO_ADMIN__') && __TYPECHO_ADMIN__) {
            return;
        }

        if (!Service::isEnabled()) {
            return;
        }

        $hostInfo = Service::detectCurrentHost();
        if (empty($hostInfo['host'])) {
            return;
        }

        $rule = Service::matchRule($hostInfo);
        if ($rule === null) {
            return;
        }

        Service::applyRuleToOptions($rule, $hostInfo);
    }
}
