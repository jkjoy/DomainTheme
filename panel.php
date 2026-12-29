<?php

use Typecho\Common;
use Typecho\Widget\Helper\Form;
use Typecho\Widget\Helper\Form\Element\Submit;
use TypechoPlugin\DomainTheme\Plugin;
use TypechoPlugin\DomainTheme\Service;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

$user->pass('administrator');

$tab = (string) $request->get('tab', 'rules');
if (!in_array($tab, ['rules', 'themes', 'theme-config'], true)) {
    $tab = 'rules';
}

$panelBaseUrl = Common::url('extending.php?panel=' . urlencode(Plugin::PANEL_PATH), $options->adminUrl);
$pluginSettingsUrl = Common::url('options-plugin.php?config=DomainTheme', $options->adminUrl);
$makePanelUrl = static function (array $query = []) use ($panelBaseUrl): string {
    return empty($query) ? $panelBaseUrl : ($panelBaseUrl . '&' . http_build_query($query));
};
$makeActionUrl = static function (array $query) use ($security): string {
    return $security->getIndex('/action/' . Plugin::ACTION_NAME . '?' . http_build_query($query));
};

$rules = Service::getRules();
$themes = Service::listThemes();
$themesMap = [];
foreach ($themes as $themeItem) {
    $themesMap[$themeItem['slug']] = $themeItem;
}

$pluginSettings = Service::getPluginSettings();
$currentHostInfo = Service::detectCurrentHost();
$currentMatchedRule = Service::matchRule($currentHostInfo, $rules);
$globalActiveTheme = Service::getGlobalActiveTheme();

// 编辑规则模式
$editRuleId = trim((string) $request->get('edit', ''));
$editingRule = $editRuleId !== '' ? Service::getRuleById($editRuleId) : null;

// 主题配置模式参数校验
$configTheme = '';
$configRule = null;
$configError = null;
if ($tab === 'theme-config') {
    $ruleIdParam = trim((string) $request->get('rule_id', ''));
    if ($ruleIdParam !== '') {
        $configRule = Service::getRuleById($ruleIdParam);
        if ($configRule === null) {
            $configError = '未找到指定的域名规则。';
        } else {
            $configTheme = $configRule['theme'];
        }
    } else {
        $configTheme = trim((string) $request->filter('slug')->get('theme', ''), './');
    }

    if ($configError === null) {
        if ($configTheme === '' || !Service::themeExists($configTheme)) {
            $configError = '指定的主题不存在或目录无效。';
        } elseif (!Service::themeHasConfig($configTheme)) {
            $configError = '主题「' . $configTheme . '」未定义 themeConfig() 自定义外观设置项。';
        }
    }
}

include 'header.php';
include 'menu.php';
?>
<style>
.dt-status-bar {
    display: flex;
    flex-wrap: wrap;
    gap: 12px 24px;
    align-items: center;
    justify-content: space-between;
    background: #fff;
    border: 1px solid #e3e6ea;
    border-radius: 3px;
    padding: 12px 16px;
    margin-bottom: 18px;
    font-size: 13px;
}
.dt-status-items {
    display: flex;
    flex-wrap: wrap;
    gap: 10px 22px;
    align-items: center;
}
.dt-badge {
    display: inline-block;
    padding: 2px 8px;
    border-radius: 2px;
    font-size: 12px;
    line-height: 1.5;
    vertical-align: middle;
}
.dt-badge-success { background: #e6f4ea; color: #1e7e34; }
.dt-badge-muted { background: #eef0f2; color: #666; }
.dt-badge-info { background: #e8f0fe; color: #1a56db; }
.dt-badge-warn { background: #fef3c7; color: #92400e; }
.dt-card {
    background: #fff;
    border: 1px solid #e3e6ea;
    border-radius: 3px;
    padding: 18px 20px;
    margin-bottom: 20px;
}
.dt-card h3 {
    margin: 0 0 14px;
    font-size: 15px;
    padding-bottom: 10px;
    border-bottom: 1px solid #eef0f2;
}
.dt-form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px 20px;
}
@media (max-width: 768px) {
    .dt-form-grid { grid-template-columns: 1fr; }
}
.dt-field label {
    display: block;
    font-weight: 600;
    margin-bottom: 5px;
    font-size: 13px;
}
.dt-field input[type="text"],
.dt-field select {
    width: 100%;
    box-sizing: border-box;
}
.dt-field .description {
    margin: 4px 0 0;
    font-size: 12px;
    color: #777;
}
.dt-field-full {
    grid-column: 1 / -1;
}
.dt-checks {
    display: flex;
    flex-wrap: wrap;
    gap: 12px 24px;
    margin-top: 6px;
}
.dt-checks label {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-weight: normal;
    cursor: pointer;
    margin: 0;
}
.dt-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    align-items: center;
}
.dt-theme-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
    gap: 18px;
}
.dt-theme-card {
    background: #fff;
    border: 1px solid #e3e6ea;
    border-radius: 3px;
    overflow: hidden;
    display: flex;
    flex-direction: column;
}
.dt-theme-card.is-active {
    border-color: #467b96;
}
.dt-theme-cover {
    height: 165px;
    background: #f3f4f6;
    overflow: hidden;
    border-bottom: 1px solid #eef0f2;
    display: flex;
    align-items: center;
    justify-content: center;
}
.dt-theme-cover img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}
.dt-theme-body {
    padding: 14px 16px;
    flex: 1;
    display: flex;
    flex-direction: column;
}
.dt-theme-title {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 6px;
}
.dt-theme-title h4 {
    margin: 0;
    font-size: 15px;
}
.dt-theme-meta {
    font-size: 12px;
    color: #777;
    margin-bottom: 8px;
}
.dt-theme-desc {
    font-size: 12px;
    color: #555;
    line-height: 1.5;
    margin: 0 0 10px;
    flex: 1;
}
.dt-theme-domains {
    margin-bottom: 12px;
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
}
.dt-theme-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding-top: 10px;
    border-top: 1px solid #f0f2f5;
}
.dt-config-header {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    background: #f8fafc;
    border: 1px solid #dce4ec;
    border-radius: 3px;
    padding: 14px 18px;
    margin-bottom: 18px;
}
.dt-config-header h3 {
    margin: 0 0 4px;
    font-size: 15px;
}
.dt-config-header p {
    margin: 0;
    font-size: 12px;
    color: #666;
}
.dt-empty {
    text-align: center;
    padding: 28px 16px;
    color: #888;
}
</style>

<main class="main">
    <div class="body container">
        <div class="typecho-page-title">
            <h2><?php _e('多域名主题'); ?></h2>
        </div>

        <div class="row typecho-page-main" role="main">
            <div class="col-mb-12">
                <ul class="typecho-option-tabs fix-tabs clearfix">
                    <li<?php echo $tab === 'rules' ? ' class="current"' : ''; ?>>
                        <a href="<?php echo Service::e($makePanelUrl(['tab' => 'rules'])); ?>">
                            <?php _e('域名映射规则 (%d)', count($rules)); ?>
                        </a>
                    </li>
                    <li<?php echo $tab === 'themes' ? ' class="current"' : ''; ?>>
                        <a href="<?php echo Service::e($makePanelUrl(['tab' => 'themes'])); ?>">
                            <?php _e('主题自定义设置 (%d)', count($themes)); ?>
                        </a>
                    </li>
                    <?php if ($tab === 'theme-config' && $configTheme !== ''): ?>
                        <li class="current">
                            <a href="<?php echo Service::e($makePanelUrl(array_filter([
                                'tab'     => 'theme-config',
                                'theme'   => $configTheme,
                                'rule_id' => $configRule ? $configRule['id'] : null,
                            ]))); ?>">
                                <?php echo Service::e($configRule
                                    ? ('域名独立设置：' . $configRule['domain'])
                                    : ('配置主题：' . $configTheme)); ?>
                            </a>
                        </li>
                    <?php endif; ?>
                    <li>
                        <a href="<?php echo Service::e($pluginSettingsUrl); ?>"><?php _e('插件全局选项'); ?></a>
                    </li>
                </ul>

                <div class="dt-status-bar">
                    <div class="dt-status-items">
                        <span>
                            <?php _e('切换开关'); ?>：
                            <?php if ($pluginSettings['enabled'] === '1'): ?>
                                <span class="dt-badge dt-badge-success"><?php _e('已开启'); ?></span>
                            <?php else: ?>
                                <span class="dt-badge dt-badge-warn"><?php _e('已暂停'); ?></span>
                            <?php endif; ?>
                        </span>
                        <span>
                            <?php _e('默认外观'); ?>：<strong><?php echo Service::e($globalActiveTheme); ?></strong>
                        </span>
                        <span>
                            <?php _e('当前访问域名'); ?>：<code><?php echo Service::e($currentHostInfo['host_with_port'] ?: '未知'); ?></code>
                            →
                            <?php if ($currentMatchedRule): ?>
                                <span class="dt-badge dt-badge-info">
                                    <?php echo Service::e('命中规则 ' . $currentMatchedRule['domain'] . ' → ' . $currentMatchedRule['theme']); ?>
                                </span>
                            <?php else: ?>
                                <span class="dt-badge dt-badge-muted"><?php _e('使用默认外观'); ?></span>
                            <?php endif; ?>
                        </span>
                    </div>
                    <div>
                        <a class="btn btn-s" href="<?php echo Service::e($pluginSettingsUrl); ?>"><?php _e('全局选项'); ?></a>
                    </div>
                </div>

                <?php if ($tab === 'rules'): ?>
                    <div class="dt-card">
                        <h3><?php _e('已绑定的域名映射规则'); ?></h3>
                        <div class="typecho-table-wrap">
                            <table class="typecho-list-table">
                                <colgroup>
                                    <col width="22%"/>
                                    <col width="16%"/>
                                    <col width="20%"/>
                                    <col width="14%"/>
                                    <col width="8%"/>
                                    <col width="20%"/>
                                </colgroup>
                                <thead>
                                <tr>
                                    <th><?php _e('访问域名'); ?></th>
                                    <th><?php _e('指向主题'); ?></th>
                                    <th><?php _e('域名选项 / 站点覆写'); ?></th>
                                    <th><?php _e('主题外观设置'); ?></th>
                                    <th><?php _e('状态'); ?></th>
                                    <th><?php _e('操作'); ?></th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php if (empty($rules)): ?>
                                    <tr>
                                        <td colspan="6" class="dt-empty">
                                            <?php _e('还没有配置域名映射规则，请在下方表单添加第一条规则。'); ?>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($rules as $rule): ?>
                                        <?php
                                        $themeInfo = $themesMap[$rule['theme']] ?? null;
                                        $hasRuleOverride = Service::hasRuleThemeConfig($rule['id']);
                                        $themeMissing = ($themeInfo === null);
                                        ?>
                                        <tr>
                                            <td>
                                                <strong><code><?php echo Service::e($rule['domain']); ?></code></strong>
                                                <?php if ($rule['note'] !== ''): ?>
                                                    <div style="font-size:12px;color:#777;margin-top:3px;">
                                                        <?php echo Service::e($rule['note']); ?>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($themeMissing): ?>
                                                    <span class="dt-badge dt-badge-warn">
                                                        <?php echo Service::e($rule['theme'] . '（目录缺失）'); ?>
                                                    </span>
                                                <?php else: ?>
                                                    <strong><?php echo Service::e($themeInfo['title']); ?></strong>
                                                    <div style="font-size:12px;color:#777;"><?php echo Service::e($rule['theme']); ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td style="font-size:12px;line-height:1.6;">
                                                <?php if ($rule['dynamic_site_url']): ?>
                                                    <span class="dt-badge dt-badge-info"><?php _e('动态站点地址'); ?></span>
                                                <?php else: ?>
                                                    <span class="dt-badge dt-badge-muted"><?php _e('固定站点地址'); ?></span>
                                                <?php endif; ?>
                                                <?php if ($rule['site_title'] !== ''): ?>
                                                    <div><?php _e('标题：'); ?><?php echo Service::e($rule['site_title']); ?></div>
                                                <?php endif; ?>
                                                <?php if ($rule['site_description'] !== ''): ?>
                                                    <div><?php _e('描述：'); ?><?php echo Service::e($rule['site_description']); ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($themeMissing || !$themeInfo['has_config']): ?>
                                                    <span class="dt-badge dt-badge-muted"><?php _e('无外观设置项'); ?></span>
                                                <?php elseif ($hasRuleOverride): ?>
                                                    <span class="dt-badge dt-badge-info"><?php _e('域名独立配置'); ?></span>
                                                <?php else: ?>
                                                    <span class="dt-badge dt-badge-muted"><?php _e('继承主题通用'); ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($rule['enabled']): ?>
                                                    <span class="dt-badge dt-badge-success"><?php _e('启用'); ?></span>
                                                <?php else: ?>
                                                    <span class="dt-badge dt-badge-muted"><?php _e('停用'); ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="dt-actions">
                                                    <a class="btn btn-xs" href="<?php echo Service::e($makePanelUrl(['tab' => 'rules', 'edit' => $rule['id']])); ?>">
                                                        <?php _e('编辑'); ?>
                                                    </a>
                                                    <?php if (!$themeMissing && $themeInfo['has_config']): ?>
                                                        <a class="btn btn-xs primary" href="<?php echo Service::e($makePanelUrl([
                                                            'tab'     => 'theme-config',
                                                            'theme'   => $rule['theme'],
                                                            'rule_id' => $rule['id'],
                                                        ])); ?>">
                                                            <?php _e('独立设置'); ?>
                                                        </a>
                                                    <?php endif; ?>
                                                    <a class="btn btn-xs" href="<?php echo Service::e($makeActionUrl([
                                                        'do' => 'toggle-rule',
                                                        'id' => $rule['id'],
                                                    ])); ?>">
                                                        <?php echo $rule['enabled'] ? _t('停用') : _t('启用'); ?>
                                                    </a>
                                                    <a class="btn btn-xs warn"
                                                       href="<?php echo Service::e($makeActionUrl([
                                                           'do' => 'delete-rule',
                                                           'id' => $rule['id'],
                                                       ])); ?>"
                                                       onclick="return confirm('确定删除域名规则 <?php echo Service::e($rule['domain']); ?> 吗？该规则对应的独立主题覆写也会一并移除。');">
                                                        <?php _e('删除'); ?>
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="dt-card">
                        <h3>
                            <?php echo $editingRule ? _t('编辑域名规则：%s', Service::e($editingRule['domain'])) : _t('添加域名映射规则'); ?>
                        </h3>
                        <form method="post" action="<?php echo Service::e($makeActionUrl(['do' => 'save-rule'])); ?>">
                            <?php if ($editingRule): ?>
                                <input type="hidden" name="id" value="<?php echo Service::e($editingRule['id']); ?>"/>
                            <?php endif; ?>
                            <div class="dt-form-grid">
                                <div class="dt-field">
                                    <label for="dt-domain"><?php _e('访问域名 *'); ?></label>
                                    <input type="text"
                                           id="dt-domain"
                                           name="domain"
                                           required
                                           placeholder="例如：blog.example.com、*.example.com 或 localhost:8080"
                                           value="<?php echo Service::e($editingRule['domain'] ?? ''); ?>"/>
                                    <p class="description"><?php _e('支持精确域名、带端口域名与通配子域名（*.example.com）。匹配优先级：精确 host:port > 精确域名 > 最长通配域名。'); ?></p>
                                </div>

                                <div class="dt-field">
                                    <label for="dt-theme"><?php _e('指向的主题模板 *'); ?></label>
                                    <select id="dt-theme" name="theme" required>
                                        <?php foreach ($themes as $themeItem): ?>
                                            <?php
                                            $selected = ($editingRule && $editingRule['theme'] === $themeItem['slug'])
                                                || (!$editingRule && $themeItem['is_active']);
                                            ?>
                                            <option value="<?php echo Service::e($themeItem['slug']); ?>"<?php echo $selected ? ' selected' : ''; ?>>
                                                <?php echo Service::e($themeItem['title'] . ' (' . $themeItem['slug'] . ')' . ($themeItem['is_active'] ? ' [当前默认]' : '')); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <p class="description"><?php _e('绑定后可在上方「主题自定义设置」配置通用主题参数，或对单条域名规则点击「独立设置」。'); ?></p>
                                </div>

                                <div class="dt-field">
                                    <label for="dt-site-title"><?php _e('自定义站点名称（可选）'); ?></label>
                                    <input type="text"
                                           id="dt-site-title"
                                           name="site_title"
                                           placeholder="留空则沿用 Typecho 全局站点名称"
                                           value="<?php echo Service::e($editingRule['site_title'] ?? ''); ?>"/>
                                </div>

                                <div class="dt-field">
                                    <label for="dt-site-desc"><?php _e('自定义站点描述（可选）'); ?></label>
                                    <input type="text"
                                           id="dt-site-desc"
                                           name="site_description"
                                           placeholder="留空则沿用 Typecho 全局站点描述"
                                           value="<?php echo Service::e($editingRule['site_description'] ?? ''); ?>"/>
                                </div>

                                <div class="dt-field">
                                    <label for="dt-site-keywords"><?php _e('自定义站点关键词（可选）'); ?></label>
                                    <input type="text"
                                           id="dt-site-keywords"
                                           name="site_keywords"
                                           placeholder="留空则沿用 Typecho 全局关键词"
                                           value="<?php echo Service::e($editingRule['site_keywords'] ?? ''); ?>"/>
                                </div>

                                <div class="dt-field">
                                    <label for="dt-note"><?php _e('规则备注（可选）'); ?></label>
                                    <input type="text"
                                           id="dt-note"
                                           name="note"
                                           placeholder="例如：主站 / 极简文档站 / 作品集域名"
                                           value="<?php echo Service::e($editingRule['note'] ?? ''); ?>"/>
                                </div>

                                <div class="dt-field dt-field-full">
                                    <div class="dt-checks">
                                        <label>
                                            <input type="checkbox" name="enabled" value="1"<?php echo (!$editingRule || !empty($editingRule['enabled'])) ? ' checked' : ''; ?>/>
                                            <span><?php _e('启用该域名规则'); ?></span>
                                        </label>
                                        <label>
                                            <input type="checkbox" name="dynamic_site_url" value="1"<?php echo (!$editingRule || !empty($editingRule['dynamic_site_url'])) ? ' checked' : ''; ?>/>
                                            <span><?php _e('动态跟随当前访问域名（推荐：自动调整 siteUrl / themeUrl / 站内链接，防止静态资源跨域或跳转回主域名）'); ?></span>
                                        </label>
                                    </div>
                                </div>
                            </div>

                            <p style="margin:16px 0 0;">
                                <button type="submit" class="btn primary">
                                    <?php echo $editingRule ? _t('保存修改') : _t('添加域名规则'); ?>
                                </button>
                                <?php if ($editingRule): ?>
                                    <a class="btn" href="<?php echo Service::e($makePanelUrl(['tab' => 'rules'])); ?>"><?php _e('取消编辑'); ?></a>
                                <?php endif; ?>
                            </p>
                        </form>
                    </div>

                <?php elseif ($tab === 'themes'): ?>
                    <p class="description" style="margin:0 0 14px;">
                        <?php _e('无需切换 Typecho 全局默认外观，即可在此独立自定义每一套已安装主题的外观设置。即使后续切换了全局默认外观，这里保存的各主题设置也不会丢失。'); ?>
                    </p>
                    <div class="dt-theme-grid">
                        <?php foreach ($themes as $themeItem): ?>
                            <div class="dt-theme-card<?php echo $themeItem['is_active'] ? ' is-active' : ''; ?>">
                                <div class="dt-theme-cover">
                                    <img src="<?php echo Service::e($themeItem['screen']); ?>"
                                         alt="<?php echo Service::e($themeItem['title']); ?>"/>
                                </div>
                                <div class="dt-theme-body">
                                    <div class="dt-theme-title">
                                        <h4><?php echo Service::e($themeItem['title']); ?></h4>
                                        <div>
                                            <?php if ($themeItem['is_active']): ?>
                                                <span class="dt-badge dt-badge-info"><?php _e('全局默认'); ?></span>
                                            <?php endif; ?>
                                            <?php if ($themeItem['has_saved']): ?>
                                                <span class="dt-badge dt-badge-success"><?php _e('已保存配置'); ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="dt-theme-meta">
                                        <?php _e('目录：'); ?><code><?php echo Service::e($themeItem['slug']); ?></code>
                                        <?php if ($themeItem['version'] !== ''): ?>
                                            &nbsp;·&nbsp;v<?php echo Service::e($themeItem['version']); ?>
                                        <?php endif; ?>
                                        <?php if ($themeItem['author'] !== ''): ?>
                                            &nbsp;·&nbsp;<?php echo Service::e($themeItem['author']); ?>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($themeItem['description'] !== ''): ?>
                                        <p class="dt-theme-desc"><?php echo Service::e(strip_tags($themeItem['description'])); ?></p>
                                    <?php endif; ?>

                                    <div class="dt-theme-domains">
                                        <?php if (empty($themeItem['bound_rules'])): ?>
                                            <span class="dt-badge dt-badge-muted"><?php _e('尚未绑定域名'); ?></span>
                                        <?php else: ?>
                                            <?php foreach ($themeItem['bound_rules'] as $boundRule): ?>
                                                <span class="dt-badge <?php echo $boundRule['enabled'] ? 'dt-badge-info' : 'dt-badge-muted'; ?>">
                                                    <?php echo Service::e($boundRule['domain']); ?>
                                                </span>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>

                                    <div class="dt-theme-footer">
                                        <?php if ($themeItem['has_config']): ?>
                                            <a class="btn primary btn-s" href="<?php echo Service::e($makePanelUrl([
                                                'tab'   => 'theme-config',
                                                'theme' => $themeItem['slug'],
                                            ])); ?>">
                                                <?php _e('自定义设置'); ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="dt-badge dt-badge-muted"><?php _e('该主题无自定义设置项'); ?></span>
                                        <?php endif; ?>
                                        <a class="btn btn-s" href="<?php echo Service::e($makePanelUrl(['tab' => 'rules'])); ?>">
                                            <?php _e('绑定域名'); ?>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                <?php elseif ($tab === 'theme-config'): ?>
                    <?php if ($configError !== null): ?>
                        <div class="dt-card">
                            <p style="color:#c0392b;margin:0 0 12px;"><?php echo Service::e($configError); ?></p>
                            <a class="btn" href="<?php echo Service::e($makePanelUrl(['tab' => 'themes'])); ?>"><?php _e('返回主题列表'); ?></a>
                        </div>
                    <?php else: ?>
                        <?php
                        $themeMeta = $themesMap[$configTheme] ?? ['title' => $configTheme, 'bound_rules' => []];
                        $isRuleMode = ($configRule !== null);
                        $hasRuleOverride = $isRuleMode && Service::hasRuleThemeConfig($configRule['id']);
                        $savedValues = Service::getEffectiveThemeConfig(
                            $configTheme,
                            $isRuleMode ? $configRule['id'] : null
                        );
                        $formAction = $makeActionUrl(array_filter([
                            'do'      => 'save-theme-config',
                            'theme'   => $configTheme,
                            'rule_id' => $isRuleMode ? $configRule['id'] : null,
                        ]));
                        $resetAction = $makeActionUrl(array_filter([
                            'do'      => 'reset-theme-config',
                            'theme'   => $configTheme,
                            'rule_id' => $isRuleMode ? $configRule['id'] : null,
                        ]));
                        ?>
                        <div class="dt-config-header">
                            <div>
                                <?php if ($isRuleMode): ?>
                                    <h3>
                                        <?php echo Service::e('域名 ' . $configRule['domain'] . ' 的主题「' . $themeMeta['title'] . '」独立设置'); ?>
                                    </h3>
                                    <p>
                                        <?php if ($hasRuleOverride): ?>
                                            <span class="dt-badge dt-badge-info"><?php _e('已启用该域名独立配置'); ?></span>
                                            <?php _e('仅对域名 %s 生效，优先级高于主题通用设置。', $configRule['domain']); ?>
                                        <?php else: ?>
                                            <span class="dt-badge dt-badge-muted"><?php _e('当前继承主题通用配置'); ?></span>
                                            <?php _e('下方表单已预填充主题通用配置；点击保存后将为 %s 创建独立的主题设置。', $configRule['domain']); ?>
                                        <?php endif; ?>
                                    </p>
                                <?php else: ?>
                                    <h3>
                                        <?php echo Service::e('主题「' . $themeMeta['title'] . '」(' . $configTheme . ') 通用外观设置'); ?>
                                    </h3>
                                    <p>
                                        <?php _e('所有指向该主题且未单独覆写的域名，都将自动加载这里的自定义设置。'); ?>
                                    </p>
                                <?php endif; ?>
                            </div>

                            <div class="dt-actions">
                                <?php if ($isRuleMode): ?>
                                    <a class="btn btn-s" href="<?php echo Service::e($makePanelUrl([
                                        'tab'   => 'theme-config',
                                        'theme' => $configTheme,
                                    ])); ?>">
                                        <?php _e('切换到主题通用配置'); ?>
                                    </a>
                                    <?php if ($hasRuleOverride): ?>
                                        <a class="btn btn-s warn"
                                           href="<?php echo Service::e($resetAction); ?>"
                                           onclick="return confirm('确定清除该域名的独立主题覆写，并恢复继承主题通用配置吗？');">
                                            <?php _e('恢复继承通用配置'); ?>
                                        </a>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <a class="btn btn-s warn"
                                       href="<?php echo Service::e($resetAction); ?>"
                                       onclick="return confirm('确定重置主题「<?php echo Service::e($configTheme); ?>」的自定义设置吗？');">
                                        <?php _e('重置默认'); ?>
                                    </a>
                                <?php endif; ?>
                                <a class="btn btn-s" href="<?php echo Service::e($makePanelUrl(['tab' => $isRuleMode ? 'rules' : 'themes'])); ?>">
                                    <?php _e('返回列表'); ?>
                                </a>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-mb-12 col-tb-8 col-tb-offset-2" role="form">
                                <?php
                                $prevTheme = $options->theme;
                                $prevThemeUrl = $options->themeUrl;
                                $options->missingTheme = null;
                                $options->theme = $configTheme;
                                $options->themeUrl = $options->themeUrl(null, $configTheme);

                                $themeExtraHtml = '';
                                $themeForm = new Form($formAction, Form::POST_METHOD);
                                $configFile = $options->themeFile($configTheme, 'functions.php');

                                ob_start();
                                try {
                                    require_once $configFile;
                                    if (function_exists('themeConfig')) {
                                        themeConfig($themeForm);
                                    }
                                    $themeExtraHtml = (string) ob_get_clean();
                                } catch (\Throwable $e) {
                                    if (ob_get_level() > 0) {
                                        ob_end_clean();
                                    }
                                    $options->theme = $prevTheme;
                                    $options->themeUrl = $prevThemeUrl;
                                    echo '<div class="message error"><p>' . Service::e('载入主题设置表单时出错：' . $e->getMessage()) . '</p></div>';
                                    $themeForm = null;
                                }

                                if ($themeForm !== null) {
                                    $inputs = $themeForm->getInputs();
                                    if (!empty($inputs)) {
                                        foreach ($inputs as $key => $val) {
                                            if (array_key_exists($key, $savedValues)) {
                                                $themeForm->getInput($key)->value($savedValues[$key]);
                                            }
                                        }
                                    }

                                    $submitLabel = $isRuleMode ? _t('保存该域名独立设置') : _t('保存主题设置');
                                    $submit = new Submit(null, null, $submitLabel);
                                    $submit->input->setAttribute('class', 'btn primary');
                                    $themeForm->addItem($submit);

                                    if ($themeExtraHtml !== '') {
                                        echo $themeExtraHtml;
                                    }
                                    $themeForm->render();
                                }

                                $options->theme = $prevTheme;
                                $options->themeUrl = $prevThemeUrl;
                                ?>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</main>

<?php
include 'copyright.php';
include 'common-js.php';
include 'form-js.php';
include 'footer.php';
?>
