<?php

namespace TypechoPlugin\DomainTheme;

use Typecho\Common;
use Typecho\Widget\Exception as WidgetException;
use Typecho\Widget\Helper\Form;
use Widget\ActionInterface;
use Widget\Base\Options as BaseOptions;
use Widget\Notice;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * DomainTheme 后台动作处理器：管理域名映射规则及独立保存/重置各主题与域名规则的外观配置。
 */
class Action extends BaseOptions implements ActionInterface
{
    /**
     * 构造返回管理面板的 URL
     */
    private function panelUrl(array $query = []): string
    {
        $base = Common::url(
            'extending.php?panel=' . urlencode(Plugin::PANEL_PATH),
            $this->options->adminUrl
        );

        if (empty($query)) {
            return $base;
        }

        return $base . '&' . http_build_query($query);
    }

    /**
     * 保存（新增或更新）域名映射规则
     */
    private function saveRule(): void
    {
        $result = Service::upsertRule([
            'id'               => $this->request->get('id', ''),
            'domain'           => $this->request->get('domain', ''),
            'theme'            => $this->request->get('theme', ''),
            'enabled'          => $this->request->get('enabled', '0') === '1',
            'dynamic_site_url' => $this->request->get('dynamic_site_url', '0') === '1',
            'site_title'       => $this->request->get('site_title', ''),
            'site_description' => $this->request->get('site_description', ''),
            'site_keywords'    => $this->request->get('site_keywords', ''),
            'note'             => $this->request->get('note', ''),
        ]);

        if (!$result['ok']) {
            Notice::alloc()->set(_t($result['error'] ?? '保存规则失败'), 'error');
            $this->response->goBack();
            return;
        }

        $rule = $result['rule'];
        // 若目标主题尚未保存过配置，自动初始化其默认表单值，防止类似 default 主题侧边栏为空
        Service::ensureThemeDefaults($rule['theme']);

        Notice::alloc()->set(
            _t('域名规则 %s → %s 已保存', $rule['domain'], $rule['theme']),
            'success'
        );
        $this->response->redirect($this->panelUrl(['tab' => 'rules']));
    }

    /**
     * 删除域名映射规则
     */
    private function deleteRule(): void
    {
        $id = trim((string) $this->request->get('id', ''));
        if ($id === '' || !Service::deleteRule($id)) {
            Notice::alloc()->set(_t('未找到要删除的域名规则'), 'error');
        } else {
            Notice::alloc()->set(_t('域名规则已删除'), 'success');
        }

        $this->response->redirect($this->panelUrl(['tab' => 'rules']));
    }

    /**
     * 切换域名规则启用状态
     */
    private function toggleRule(): void
    {
        $id = trim((string) $this->request->get('id', ''));
        $rule = $id !== '' ? Service::toggleRule($id) : null;

        if ($rule === null) {
            Notice::alloc()->set(_t('未找到指定的域名规则'), 'error');
        } else {
            Notice::alloc()->set(
                _t('域名规则 %s 已%s', $rule['domain'], $rule['enabled'] ? '启用' : '停用'),
                'success'
            );
        }

        $this->response->redirect($this->panelUrl(['tab' => 'rules']));
    }

    /**
     * 保存某个主题（或某条域名规则独立覆盖）的外观自定义设置
     */
    private function saveThemeConfig(): void
    {
        $theme = trim((string) $this->request->filter('slug')->get('theme', ''), './');
        $ruleId = trim((string) $this->request->get('rule_id', ''));

        $rule = null;
        if ($ruleId !== '') {
            $rule = Service::getRuleById($ruleId);
            if ($rule === null) {
                throw new WidgetException(_t('指定的域名规则不存在'), 404);
            }
            $theme = $rule['theme'];
        }

        if (!Service::themeExists($theme)) {
            throw new WidgetException(_t('指定的主题不存在'), 404);
        }

        if (!Service::themeHasConfig($theme)) {
            throw new WidgetException(_t('该主题未提供自定义外观设置（themeConfig）'), 404);
        }

        $configFile = $this->options->themeFile($theme, 'functions.php');
        if (!file_exists($configFile)) {
            throw new WidgetException(_t('主题配置文件不存在'), 404);
        }

        // 临时将 Options 指向目标主题，确保 themeConfig 内部读取 themeUrl/theme 时结果准确
        $prevTheme = $this->options->theme;
        $prevThemeUrl = $this->options->themeUrl;
        $this->options->missingTheme = null;
        $this->options->theme = $theme;
        $this->options->themeUrl = $this->options->themeUrl(null, $theme);

        $form = new Form();
        ob_start();
        try {
            require_once $configFile;
            if (!function_exists('themeConfig')) {
                ob_end_clean();
                throw new WidgetException(_t('该主题未定义 themeConfig 函数'), 404);
            }
            themeConfig($form);
        } catch (\Throwable $e) {
            if (ob_get_level() > 0) {
                ob_end_clean();
            }
            $this->options->theme = $prevTheme;
            $this->options->themeUrl = $prevThemeUrl;
            throw $e;
        }
        ob_end_clean();

        // 表单校验失败时交由 Typecho 原生表单 Cookie 回显错误信息
        if ($form->validate()) {
            $this->options->theme = $prevTheme;
            $this->options->themeUrl = $prevThemeUrl;
            $this->response->goBack();
            return;
        }

        $settings = $form->getAllRequest();

        $this->options->theme = $prevTheme;
        $this->options->themeUrl = $prevThemeUrl;

        if ($rule !== null) {
            Service::saveRuleThemeConfig($rule['id'], $settings);
            Notice::alloc()->set(
                _t('域名 %s 的主题「%s」独立设置已保存', $rule['domain'], $theme),
                'success'
            );
            $this->response->redirect($this->panelUrl([
                'tab'     => 'theme-config',
                'theme'   => $theme,
                'rule_id' => $rule['id'],
            ]));
            return;
        }

        Service::saveThemeConfig($theme, $settings);
        Notice::alloc()->set(_t('主题「%s」的自定义设置已保存', $theme), 'success');
        $this->response->redirect($this->panelUrl([
            'tab'   => 'theme-config',
            'theme' => $theme,
        ]));
    }

    /**
     * 重置主题通用配置，或清除单条域名规则的独立覆盖配置
     */
    private function resetThemeConfig(): void
    {
        $theme = trim((string) $this->request->filter('slug')->get('theme', ''), './');
        $ruleId = trim((string) $this->request->get('rule_id', ''));

        if ($ruleId !== '') {
            $rule = Service::getRuleById($ruleId);
            if ($rule === null) {
                Notice::alloc()->set(_t('未找到指定的域名规则'), 'error');
                $this->response->redirect($this->panelUrl(['tab' => 'rules']));
                return;
            }

            Service::resetRuleThemeConfig($rule['id']);
            Notice::alloc()->set(
                _t('已清除域名 %s 的独立主题覆写，现恢复继承主题「%s」的通用配置', $rule['domain'], $rule['theme']),
                'success'
            );
            $this->response->redirect($this->panelUrl([
                'tab'     => 'theme-config',
                'theme'   => $rule['theme'],
                'rule_id' => $rule['id'],
            ]));
            return;
        }

        if (!Service::themeExists($theme)) {
            Notice::alloc()->set(_t('指定的主题不存在'), 'error');
            $this->response->redirect($this->panelUrl(['tab' => 'themes']));
            return;
        }

        Service::resetThemeConfig($theme);
        Notice::alloc()->set(_t('已重置主题「%s」的自定义设置', $theme), 'success');
        $this->response->redirect($this->panelUrl([
            'tab'   => 'theme-config',
            'theme' => $theme,
        ]));
    }

    /**
     * 动作分发入口
     */
    public function action()
    {
        $this->user->pass('administrator');
        $this->security->protect();

        $do = (string) $this->request->get('do', '');
        switch ($do) {
            case 'save-rule':
                $this->saveRule();
                break;
            case 'delete-rule':
                $this->deleteRule();
                break;
            case 'toggle-rule':
                $this->toggleRule();
                break;
            case 'save-theme-config':
                $this->saveThemeConfig();
                break;
            case 'reset-theme-config':
                $this->resetThemeConfig();
                break;
            default:
                $this->response->redirect($this->panelUrl());
                break;
        }
    }
}
