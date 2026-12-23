<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>应用设置</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        html, body { height: 100%; margin: 0; padding: 0; background: #f5f5f5; }
        *, *::before, *::after { box-sizing: border-box; }
        .pear-container { padding-bottom: 70px; }
        .setting-card { background: #fff; border-radius: var(--global-border-radius); padding: 0 15px 15px; }
        .setting-card .layui-tab { margin: 0; }
        .setting-card .layui-tab-title li { padding: 0 15px; }
        .setting-card .layui-tab-item { padding: 15px 0 0; }
        .extension-tabs { position: relative; margin-top: 0 !important; }
        .extension-tabs > .layui-tab-title { padding-right: 100px; }
        .extension-sync-settings-btn { position: absolute; top: 6px; right: 0; z-index: 2; height: 28px; line-height: 28px; padding: 0 10px; margin: 0; }
        .sync-settings-actions { display: flex; justify-content: flex-end; gap: 8px; padding: 4px 0 16px; }
        .sync-settings-actions .layui-btn { margin: 0; }
        .extension-tabs .layui-tab-title li { padding: 0 12px; }
        .extension-tabs > .layui-tab-content > .layui-tab-item { padding-top: 12px; }
        .layui-form-label { white-space: nowrap; }
        .field-tips { font-size: 14px; color: #5f5f5f; cursor: help; margin-left: 4px; vertical-align: middle; }
        .field-tips:hover { color: #1e9fff; }
        .save-bar { position: fixed; bottom: 0; left: 0; right: 0; height: 52px; background: #fff; border-top: 1px solid #e6e6e6; z-index: 999; text-align: right; }
        .save-bar .button-container { display: inline-block; padding-right: 15px; }
        .save-bar .button-container button { margin-left: 10px; }
        .connector-pane { padding: 0 0 5px; }
        .connector-layout-card,
        .connector-side-card { border: 1px solid #e6e6e6; border-radius: var(--global-border-radius); padding: 12px 15px; background: #fff; }
        .connector-layout-card { min-height: 100%; }
        .connector-card-title { display: flex; align-items: center; gap: 6px; padding-bottom: 10px; margin-bottom: 10px; border-bottom: 1px solid #e6e6e6; font-size: 14px; font-weight: 600; color: #000; }
        .connector-task-block + .connector-task-block { margin-top: 14px; padding-top: 14px; border-top: 1px dashed #e6e6e6; }
        .connector-task-label { margin-bottom: 8px; font-size: 13px; font-weight: 600; color: #000; }
        .connector-task-hint { font-size: 12px; line-height: 20px; color: #5f5f5f; word-break: break-word; }
        .connector-task-code { font-family: Consolas, monospace; font-size: 12px; color: #1e9fff; background: #f5f5f5; padding: 0 4px; border-radius: 2px; }
        .connector-task-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; }
        .connector-task-actions .layui-btn { margin: 0; }
        .connector-time-selects { display: flex; align-items: center; gap: 6px; }
        .connector-time-selects > .layui-form-select { flex: 1; min-width: 0; }
        .connector-time-sep { flex: 0 0 auto; color: #5f5f5f; }
        .connector-state { display: flex; align-items: center; gap: 8px; padding-top: 4px; }
        .connector-state-text { font-size: 13px; color: #5f5f5f; }
        .connector-rules { max-height: 360px; overflow-y: auto; padding-right: 4px; }
        .connector-rule-label { overflow: hidden; text-overflow: ellipsis; }
        .connector-sub { margin-top: 12px; display: flex; align-items: center; justify-content: space-between; gap: 8px; }
        .connector-sub-name { font-size: 14px; font-weight: 600; color: #000; }
        .connector-badge { display: inline-block; padding: 1px 8px; border-radius: 10px; font-size: 12px; line-height: 20px; }
        .connector-badge-on { background: #f5f5f5; color: #16b777; border: 1px solid #16b777; }
        .connector-badge-off { background: #f5f5f5; color: #ff5722; border: 1px solid #ff5722; }
        .connector-desc { margin: 8px 0 12px; font-size: 12px; line-height: 20px; color: #5f5f5f; }
        .connector-note { margin-bottom: 10px; padding: 8px 10px; border-radius: 4px; background: #f5f5f5; color: #ff5722; font-size: 12px; line-height: 19px; }
        .connector-pane .layui-form-item { margin-bottom: 8px; }
        .connector-pane .layui-form-label { font-size: 12px; color: #5f5f5f; text-align: left; }
        .connector-actions { display: flex; gap: 8px; margin-top: 10px; }
        .connector-actions .layui-btn { flex: 1; margin: 0; padding: 0 8px; }
        .connector-progress { margin-top: 12px; }
        .connector-progress-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 6px; font-size: 12px; color: #5f5f5f; }
        .connector-progress .layui-progress { height: 8px; background: #f5f5f5; }
        .connector-progress .layui-progress-bar { height: 8px; background: #1e9fff; }
        .connector-status { margin-top: 12px; padding-top: 10px; border-top: 1px dashed #e6e6e6; font-size: 12px; line-height: 21px; color: #5f5f5f; }
        .connector-status-row { display: flex; gap: 6px; }
        .connector-status-key { flex: 0 0 56px; color: #5f5f5f; }
        .connector-status-val { flex: 1; min-width: 0; color: #000; word-break: break-all; }
        .connector-status-detail { margin-top: 2px; color: #5f5f5f; word-break: break-all; }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { transition-duration: 0.01ms !important; animation-duration: 0.01ms !important; scroll-behavior: auto !important; }
        }
    </style>
    @include('cmspro.knowledge::Admin.partials.permission-script')
</head>
<body>
@php
    $admin = auth('admin')->user();
    $canManage = $admin && ($admin->isSuperAdmin() || $admin->hasPermission('cmspro.knowledge.settings.manage'));
    $hasGroups = is_array($groupList) && count($groupList) > 0;
    $connectorPanel = is_array($connectorPanel ?? null) ? $connectorPanel : [];
    $connectorInstalled = ! empty($connectorPanel['installed']);
    $connectorInfo = is_array($connectorPanel['connector'] ?? null) ? $connectorPanel['connector'] : [];
    $connectorRules = is_array($connectorPanel['rules'] ?? null) ? $connectorPanel['rules'] : [];
    $connectorBases = is_array($connectorPanel['bases'] ?? null) ? $connectorPanel['bases'] : [];
    $connectorFrequency = is_array($connectorPanel['frequency_options'] ?? null) ? $connectorPanel['frequency_options'] : [];
    $currentFrequency = (int) ($connectorInfo['sync_frequency'] ?? 0);
    $currentTime = (string) ($connectorInfo['sync_time'] ?? '00:00');
    [$currentHour, $currentMinute] = array_pad(explode(':', $currentTime), 2, '00');
    $connectorStats = is_array($connectorInfo['last_stats'] ?? null) ? $connectorInfo['last_stats'] : [];
    $contentConnectorPanel = is_array($contentConnectorPanel ?? null) ? $contentConnectorPanel : [];
    $contentConnectorInstalled = ! empty($contentConnectorPanel['installed']);
    $contentConnectorInfo = is_array($contentConnectorPanel['connector'] ?? null) ? $contentConnectorPanel['connector'] : [];
    $contentConnectorRules = is_array($contentConnectorPanel['rules'] ?? null) ? $contentConnectorPanel['rules'] : [];
    $contentConnectorBases = is_array($contentConnectorPanel['bases'] ?? null) ? $contentConnectorPanel['bases'] : [];
    $contentConnectorFrequency = is_array($contentConnectorPanel['frequency_options'] ?? null) ? $contentConnectorPanel['frequency_options'] : [];
    $currentContentFrequency = (int) ($contentConnectorInfo['sync_frequency'] ?? 0);
    $currentContentTime = (string) ($contentConnectorInfo['sync_time'] ?? '00:00');
    [$currentContentHour, $currentContentMinute] = array_pad(explode(':', $currentContentTime), 2, '00');
    $contentConnectorStats = is_array($contentConnectorInfo['last_stats'] ?? null) ? $contentConnectorInfo['last_stats'] : [];
    $taskmgrInstalled = ! empty($taskmgrInstalled ?? false);
@endphp
<div class="pear-container">
    <div class="layui-row">
        <div class="layui-col-md12">
            <div class="setting-card">
                <div class="layui-tab layui-tab-brief" lay-filter="settingsTab">
                    <ul class="layui-tab-title">
                        @if($hasGroups)
                            @foreach($groupList as $gi => $group)
                                <li class="@if($gi === 0) layui-this @endif">{{ $group['title'] }}</li>
                            @endforeach
                        @else
                            <li class="layui-this">检索设置</li>
                        @endif
                        <li>拓展功能</li>
                    </ul>
                    <div class="layui-tab-content">
                        @if(! $hasGroups)
                        <div class="layui-tab-item layui-show">
                            <div style="padding: 40px 0;text-align:center;color:#5f5f5f;">
                                <i class="layui-icon layui-icon-set" style="display:block;font-size:48px;color:#5f5f5f;margin-bottom:10px;"></i>
                                尚未初始化应用配置，请重新安装或升级应用后再试。
                            </div>
                        </div>
                        @else
                        @foreach($groupList as $gi => $group)
                        <div class="layui-tab-item @if($gi === 0) layui-show @endif">
                            <div class="layui-form" lay-filter="settingsForm">
                            @foreach($group['items'] as $item)
                                    @php
                                        $name = $item['name'];
                                        $value = (string) ($item['value'] ?? '');
                                        $type = $item['type'] ?? 'text';
                                        $tips = (string) ($item['tips'] ?? '');
                                    @endphp
                                    <div class="layui-form-item">
                                        <label class="layui-form-label">{{ $item['title'] }}@if($tips !== '')<i class="layui-icon layui-icon-tips field-tips" data-tips="{{ $tips }}"></i>@endif</label>
                                        <div class="layui-input-block">
                                            @if($type === 'switch')
                                                <input type="checkbox" name="cfg_{{ $name }}" lay-skin="switch" lay-text="开启|关闭" data-config="{{ $name }}" data-type="switch" value="1" @if($value === '1') checked @endif @if(! $canManage) disabled @endif>
                                            @elseif($type === 'select')
                                                @php $options = is_array($item['options'] ?? null) ? $item['options'] : []; @endphp
                                                <select name="cfg_{{ $name }}" data-config="{{ $name }}" data-type="select" lay-search @if(! $canManage) disabled @endif>
                                                    @foreach($options as $optValue => $optLabel)
                                                        <option value="{{ $optValue }}" @if((string) $optValue === $value) selected @endif>{{ $optLabel }}</option>
                                                    @endforeach
                                                </select>
                                            @elseif($type === 'textarea')
                                                <textarea name="cfg_{{ $name }}" data-config="{{ $name }}" data-type="textarea" class="layui-textarea" style="min-height: 90px;" placeholder="请输入{{ $item['title'] }}" @if(! $canManage) readonly @endif>{{ $value }}</textarea>
                                            @elseif($type === 'number')
                                                <input type="number" name="cfg_{{ $name }}" data-config="{{ $name }}" data-type="number" value="{{ $value }}" placeholder="请输入{{ $item['title'] }}" class="layui-input" autocomplete="off" @if(! $canManage) readonly @endif>
                                            @else
                                                <input type="text" name="cfg_{{ $name }}" data-config="{{ $name }}" data-type="text" value="{{ $value }}" placeholder="请输入{{ $item['title'] }}" class="layui-input" autocomplete="off" @if(! $canManage) readonly @endif>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                        @endforeach
                        @endif
                        <div class="layui-tab-item">
                            <div class="layui-tab layui-tab-brief extension-tabs" lay-filter="extensionTab">
                                <ul class="layui-tab-title">
                                    <li class="layui-this">Markdown 文档同步</li>
                                    <li>站点内容同步</li>
                                </ul>
                                <button type="button" id="syncSettingsBtn" class="layui-btn layui-btn-primary layui-btn-sm extension-sync-settings-btn @if(! $canManage) layui-btn-disabled @endif" data-permission="cmspro.knowledge.settings.manage" @if(! $canManage) disabled @endif>
                                    <i class="layui-icon layui-icon-set"></i> 同步设置
                                </button>
                                <div class="layui-tab-content">
                                    {{-- Markdown 文档同步 --}}
                                    <div class="layui-tab-item layui-show">
                                        <div class="connector-pane">
                                            <div class="layui-row layui-col-space15">
                                                <div class="layui-col-md8 layui-col-sm12">
                                                    <div class="connector-layout-card">
                                                        <div class="connector-card-title"><i class="layui-icon layui-icon-transfer"></i> 同步配置</div>
                                                        <div class="connector-state">
                                                            <span class="connector-state-text">连接状态</span>
                                                            @if($connectorInstalled)
                                                                <span class="connector-badge connector-badge-on">已启用</span>
                                                            @else
                                                                <span class="connector-badge connector-badge-off">未启用</span>
                                                            @endif
                                                        </div>
                                                        <div class="connector-desc">连接「Markdown文档」应用，将目录树按一级目录映射同步为知识库文档；同步文档只读，修改请回原文档应用。</div>
                                                        @if(! $connectorInstalled)
                                                            <div class="connector-note">未检测到已启用的「Markdown文档」应用，同步暂不可用，请先安装并启用该应用。</div>
                                                        @endif
                                                        <form class="layui-form" lay-filter="connectorForm" onsubmit="return false;">
                                                            <div class="connector-rules">
                                                                @foreach($connectorRules as $rule)
                                                                    <div class="layui-form-item">
                                                                        <label class="layui-form-label connector-rule-label" title="{{ $rule['source_path'] }}">{{ $rule['source_path'] }}</label>
                                                                        <div class="layui-input-block">
                                                                            <select name="rule_kb_{{ $loop->index }}" data-rule-path="{{ $rule['source_path'] }}" lay-search @if(! $canManage) disabled @endif>
                                                                                <option value="0" @if((int) $rule['kb_id'] === 0) selected @endif>自动：{{ $rule['auto_kb_name'] }}</option>
                                                                                @foreach($connectorBases as $base)
                                                                                    <option value="{{ $base['id'] }}" @if((int) $base['id'] === (int) $rule['kb_id']) selected @endif>{{ $base['name'] }}</option>
                                                                                @endforeach
                                                                            </select>
                                                                        </div>
                                                                    </div>
                                                                @endforeach
                                                            </div>
                                                        </form>
                                                        <div class="connector-actions">
                                                            <button type="button" class="layui-btn layui-btn-primary layui-btn-sm @if(! $canManage) layui-btn-disabled @endif" id="connectorSaveBtn" data-permission="cmspro.knowledge.settings.manage" @if(! $canManage) disabled @endif>
                                                                <i class="layui-icon layui-icon-ok"></i> 保存配置
                                                            </button>
                                                            <button type="button" class="layui-btn layui-btn-normal layui-btn-sm @if(! $connectorInstalled || ! $canManage) layui-btn-disabled @endif" id="connectorSyncBtn" data-permission="cmspro.knowledge.settings.manage" @if(! $connectorInstalled || ! $canManage) disabled @endif>
                                                                <i class="layui-icon layui-icon-refresh"></i> 立即同步
                                                            </button>
                                                        </div>
                                                        <div class="connector-progress" id="connectorProgressBox" style="display:none;">
                                                            <div class="connector-progress-head">
                                                                <span id="connectorProgressLabel">等待同步</span>
                                                                <span id="connectorProgressPercent">0%</span>
                                                            </div>
                                                            <div class="layui-progress" lay-showpercent="false">
                                                                <div class="layui-progress-bar" id="connectorProgressBar" lay-percent="0%" style="width:0%;"></div>
                                                            </div>
                                                        </div>
                                                        <div class="connector-status">
                                                            <div class="connector-status-row">
                                                                <span class="connector-status-key">最近同步</span>
                                                                <span class="connector-status-val" id="connectorLastSync">{{ ($connectorInfo['last_sync_at'] ?? '') !== '' ? $connectorInfo['last_sync_at'] : '尚未同步' }}</span>
                                                            </div>
                                                            <div class="connector-status-row">
                                                                <span class="connector-status-key">同步状态</span>
                                                                <span class="connector-status-val" id="connectorLastStatus">{{ $connectorInfo['last_sync_status_label'] ?? '未同步' }}</span>
                                                            </div>
                                                            <div class="connector-status-detail" id="connectorStatsDetail">新增 {{ (int) ($connectorStats['created'] ?? 0) }} · 更新 {{ (int) ($connectorStats['updated'] ?? 0) }} · 跳过 {{ (int) ($connectorStats['skipped'] ?? 0) }} · 源缺失 {{ (int) ($connectorStats['missing'] ?? 0) }} · 失败 {{ (int) ($connectorStats['failed'] ?? 0) }}</div>
                                                            <div class="connector-status-detail" id="connectorMessage">{{ ($connectorInfo['last_sync_message'] ?? '') !== '' ? $connectorInfo['last_sync_message'] : '—' }}</div>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="layui-col-md4 layui-col-sm12">
                                                    <div class="connector-side-card">
                                                        <div class="connector-card-title"><i class="layui-icon layui-icon-date"></i> 定时任务</div>
                                                        <div class="connector-task-block">
                                                            <div class="connector-task-label">自动同步</div>
                                                            <div class="layui-form" lay-filter="connectorScheduleForm">
                                                                <div class="layui-form-item">
                                                                    <label class="layui-form-label">同步频率</label>
                                                                    <div class="layui-input-block">
                                                                        <select id="connectorFrequency" name="sync_frequency" lay-filter="connectorFrequencySelect" @if(! $canManage) disabled @endif>
                                                                            @foreach($connectorFrequency as $minutes => $label)
                                                                                <option value="{{ $minutes }}" @if((int) $minutes === $currentFrequency) selected @endif>{{ $label }}</option>
                                                                            @endforeach
                                                                        </select>
                                                                    </div>
                                                                </div>
                                                                <div class="layui-form-item" id="connectorDailyTimeRow" style="@if($currentFrequency !== 1440) display:none; @endif">
                                                                    <label class="layui-form-label">执行时间</label>
                                                                    <div class="layui-input-block connector-time-selects">
                                                                        <select id="connectorHour" name="sync_hour" lay-search @if(! $canManage) disabled @endif>
                                                                            @for($h = 0; $h < 24; $h++)
                                                                                <option value="{{ sprintf('%02d', $h) }}" @if(sprintf('%02d', $h) === $currentHour) selected @endif>{{ sprintf('%02d', $h) }} 时</option>
                                                                            @endfor
                                                                        </select>
                                                                        <span class="connector-time-sep">:</span>
                                                                        <select id="connectorMinute" name="sync_minute" lay-search @if(! $canManage) disabled @endif>
                                                                            @for($m = 0; $m < 60; $m++)
                                                                                <option value="{{ sprintf('%02d', $m) }}" @if(sprintf('%02d', $m) === $currentMinute) selected @endif>{{ sprintf('%02d', $m) }} 分</option>
                                                                            @endfor
                                                                        </select>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="connector-task-hint" style="margin-top:8px;">应用启用后内建 Laravel 调度任务 <span class="connector-task-code">cmspro.knowledge.mddoc-sync</span> 每分钟检查一次，按所选频率执行（每天按执行时间触发）；修改频率或时间后请点击左侧「保存配置」生效。</div>
                                                        </div>
                                                        <div class="connector-task-block">
                                                            <div class="connector-task-label">任务管理注册</div>
                                                            @if($taskmgrInstalled)
                                                                <div id="connectorTaskInfo" class="connector-task-hint">查询任务注册状态中…</div>
                                                                <div class="connector-task-actions">
                                                                    <button type="button" id="connectorRegisterTaskBtn" class="layui-btn layui-btn-normal layui-btn-sm @if(! $canManage) layui-btn-disabled @endif" data-permission="cmspro.knowledge.settings.manage" @if(! $canManage) disabled @endif>
                                                                        <i class="layui-icon layui-icon-add-1"></i> 一键注册到任务管理
                                                                    </button>
                                                                    <a href="/admin/cmspro/taskmgr" target="_blank" class="layui-btn layui-btn-primary layui-btn-sm">
                                                                        <i class="layui-icon layui-icon-link"></i> 前往任务管理
                                                                    </a>
                                                                </div>
                                                                <div class="connector-task-hint" style="margin-top:8px;">注册后由「任务管理」按已保存的自动同步频率调度（每天按所选执行时间）并记录执行日志；已注册时再次点击会按当前频率与时间更新执行周期。</div>
                                                            @else
                                                                <div class="connector-task-hint">可将自动同步注册到「任务管理」（cmspro.taskmgr）统一调度并查看执行日志；当前未安装该应用。未注册时仍由应用内建 Laravel 调度执行，请确保服务器已配置 schedule:run。</div>
                                                                <div class="connector-task-actions">
                                                                    <a href="{{ route('admin.app.market') }}" target="_blank" class="layui-btn layui-btn-normal layui-btn-sm">
                                                                        <i class="layui-icon layui-icon-app"></i> 前往应用市场安装
                                                                    </a>
                                                                </div>
                                                            @endif
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    {{-- 站点内容同步 --}}
                                    <div class="layui-tab-item">
                                        <div class="connector-pane">
                                            <div class="layui-row layui-col-space15">
                                                <div class="layui-col-md8 layui-col-sm12">
                                                    <div class="connector-layout-card">
                                                        <div class="connector-card-title"><i class="layui-icon layui-icon-transfer"></i> 同步配置</div>
                                                        <div class="connector-state">
                                                            <span class="connector-state-text">连接状态</span>
                                                            @if($contentConnectorInstalled)
                                                                <span class="connector-badge connector-badge-on">已启用</span>
                                                            @else
                                                                <span class="connector-badge connector-badge-off">未启用</span>
                                                            @endif
                                                        </div>
                                                        <div class="connector-desc">关联「内容管理」中的已发布内容，按内容分类映射同步为知识库文档；草稿、下线或删除的内容同步时标记源缺失，同步文档只读，修改请回内容管理。</div>
                                                        @if(! $contentConnectorInstalled)
                                                            <div class="connector-note">未检测到可用的内容管理数据表，站点内容同步暂不可用。</div>
                                                        @endif
                                                        <form class="layui-form" lay-filter="contentConnectorForm" onsubmit="return false;">
                                                            <div class="connector-rules">
                                                                @foreach($contentConnectorRules as $rule)
                                                                    <div class="layui-form-item">
                                                                        <label class="layui-form-label connector-rule-label" title="{{ $rule['label'] }}">{{ $rule['label'] }}</label>
                                                                        <div class="layui-input-block">
                                                                            <select name="content_rule_kb_{{ $loop->index }}" data-rule-path="{{ $rule['source_path'] }}" lay-search @if(! $canManage) disabled @endif>
                                                                                <option value="0" @if((int) $rule['kb_id'] === 0) selected @endif>自动：{{ $rule['auto_kb_name'] }}</option>
                                                                                @foreach($contentConnectorBases as $base)
                                                                                    <option value="{{ $base['id'] }}" @if((int) $base['id'] === (int) $rule['kb_id']) selected @endif>{{ $base['name'] }}</option>
                                                                                @endforeach
                                                                            </select>
                                                                        </div>
                                                                    </div>
                                                                @endforeach
                                                            </div>
                                                        </form>
                                                        <div class="connector-actions">
                                                            <button type="button" class="layui-btn layui-btn-primary layui-btn-sm @if(! $canManage) layui-btn-disabled @endif" id="contentConnectorSaveBtn" data-permission="cmspro.knowledge.settings.manage" @if(! $canManage) disabled @endif>
                                                                <i class="layui-icon layui-icon-ok"></i> 保存配置
                                                            </button>
                                                            <button type="button" class="layui-btn layui-btn-normal layui-btn-sm @if(! $contentConnectorInstalled || ! $canManage) layui-btn-disabled @endif" id="contentConnectorSyncBtn" data-permission="cmspro.knowledge.settings.manage" @if(! $contentConnectorInstalled || ! $canManage) disabled @endif>
                                                                <i class="layui-icon layui-icon-refresh"></i> 立即同步
                                                            </button>
                                                        </div>
                                                        <div class="connector-progress" id="contentConnectorProgressBox" style="display:none;">
                                                            <div class="connector-progress-head">
                                                                <span id="contentConnectorProgressLabel">等待同步</span>
                                                                <span id="contentConnectorProgressPercent">0%</span>
                                                            </div>
                                                            <div class="layui-progress" lay-showpercent="false">
                                                                <div class="layui-progress-bar" id="contentConnectorProgressBar" lay-percent="0%" style="width:0%;"></div>
                                                            </div>
                                                        </div>
                                                        <div class="connector-status">
                                                            <div class="connector-status-row">
                                                                <span class="connector-status-key">最近同步</span>
                                                                <span class="connector-status-val" id="contentConnectorLastSync">{{ ($contentConnectorInfo['last_sync_at'] ?? '') !== '' ? $contentConnectorInfo['last_sync_at'] : '尚未同步' }}</span>
                                                            </div>
                                                            <div class="connector-status-row">
                                                                <span class="connector-status-key">同步状态</span>
                                                                <span class="connector-status-val" id="contentConnectorLastStatus">{{ $contentConnectorInfo['last_sync_status_label'] ?? '未同步' }}</span>
                                                            </div>
                                                            <div class="connector-status-detail" id="contentConnectorStatsDetail">新增 {{ (int) ($contentConnectorStats['created'] ?? 0) }} · 更新 {{ (int) ($contentConnectorStats['updated'] ?? 0) }} · 跳过 {{ (int) ($contentConnectorStats['skipped'] ?? 0) }} · 源缺失 {{ (int) ($contentConnectorStats['missing'] ?? 0) }} · 失败 {{ (int) ($contentConnectorStats['failed'] ?? 0) }}</div>
                                                            <div class="connector-status-detail" id="contentConnectorMessage">{{ ($contentConnectorInfo['last_sync_message'] ?? '') !== '' ? $contentConnectorInfo['last_sync_message'] : '—' }}</div>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="layui-col-md4 layui-col-sm12">
                                                    <div class="connector-side-card">
                                                        <div class="connector-card-title"><i class="layui-icon layui-icon-date"></i> 定时任务</div>
                                                        <div class="connector-task-block">
                                                            <div class="connector-task-label">自动同步</div>
                                                            <div class="layui-form" lay-filter="contentConnectorScheduleForm">
                                                                <div class="layui-form-item">
                                                                    <label class="layui-form-label">同步频率</label>
                                                                    <div class="layui-input-block">
                                                                        <select id="contentConnectorFrequency" name="sync_frequency" lay-filter="contentConnectorFrequencySelect" @if(! $canManage) disabled @endif>
                                                                            @foreach($contentConnectorFrequency as $minutes => $label)
                                                                                <option value="{{ $minutes }}" @if((int) $minutes === $currentContentFrequency) selected @endif>{{ $label }}</option>
                                                                            @endforeach
                                                                        </select>
                                                                    </div>
                                                                </div>
                                                                <div class="layui-form-item" id="contentConnectorDailyTimeRow" style="@if($currentContentFrequency !== 1440) display:none; @endif">
                                                                    <label class="layui-form-label">执行时间</label>
                                                                    <div class="layui-input-block connector-time-selects">
                                                                        <select id="contentConnectorHour" name="sync_hour" lay-search @if(! $canManage) disabled @endif>
                                                                            @for($h = 0; $h < 24; $h++)
                                                                                <option value="{{ sprintf('%02d', $h) }}" @if(sprintf('%02d', $h) === $currentContentHour) selected @endif>{{ sprintf('%02d', $h) }} 时</option>
                                                                            @endfor
                                                                        </select>
                                                                        <span class="connector-time-sep">:</span>
                                                                        <select id="contentConnectorMinute" name="sync_minute" lay-search @if(! $canManage) disabled @endif>
                                                                            @for($m = 0; $m < 60; $m++)
                                                                                <option value="{{ sprintf('%02d', $m) }}" @if(sprintf('%02d', $m) === $currentContentMinute) selected @endif>{{ sprintf('%02d', $m) }} 分</option>
                                                                            @endfor
                                                                        </select>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="connector-task-hint" style="margin-top:8px;">应用启用后内建 Laravel 调度任务 <span class="connector-task-code">cmspro.knowledge.content-sync</span> 每分钟检查一次，按所选频率执行（每天按执行时间触发）；修改频率或时间后请点击左侧「保存配置」生效。</div>
                                                        </div>
                                                        <div class="connector-task-block">
                                                            <div class="connector-task-label">任务管理注册</div>
                                                            @if($taskmgrInstalled)
                                                                <div id="contentConnectorTaskInfo" class="connector-task-hint">查询任务注册状态中…</div>
                                                                <div class="connector-task-actions">
                                                                    <button type="button" id="contentConnectorRegisterTaskBtn" class="layui-btn layui-btn-normal layui-btn-sm @if(! $canManage) layui-btn-disabled @endif" data-permission="cmspro.knowledge.settings.manage" @if(! $canManage) disabled @endif>
                                                                        <i class="layui-icon layui-icon-add-1"></i> 一键注册到任务管理
                                                                    </button>
                                                                    <a href="/admin/cmspro/taskmgr" target="_blank" class="layui-btn layui-btn-primary layui-btn-sm">
                                                                        <i class="layui-icon layui-icon-link"></i> 前往任务管理
                                                                    </a>
                                                                </div>
                                                                <div class="connector-task-hint" style="margin-top:8px;">注册后由「任务管理」按已保存的自动同步频率调度（每天按所选执行时间）并记录执行日志；已注册时再次点击会按当前频率与时间更新执行周期。</div>
                                                            @else
                                                                <div class="connector-task-hint">可将自动同步注册到「任务管理」（cmspro.taskmgr）统一调度并查看执行日志；当前未安装该应用。未注册时仍由应用内建 Laravel 调度执行，请确保服务器已配置 schedule:run。</div>
                                                                <div class="connector-task-actions">
                                                                    <a href="{{ route('admin.app.market') }}" target="_blank" class="layui-btn layui-btn-normal layui-btn-sm">
                                                                        <i class="layui-icon layui-icon-app"></i> 前往应用市场安装
                                                                    </a>
                                                                </div>
                                                            @endif
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div id="syncSettingsDialog" style="display:none;">
    <div class="sync-settings-body" style="padding:18px 20px 0;">
        <form class="sync-settings-form" lay-filter="syncSettingsForm" onsubmit="return false;">
            <div class="layui-form-item">
                <label class="layui-form-label">同步来源</label>
                <div class="layui-input-block">
                    <select name="sync_source" lay-filter="syncSettingsSource">
                        <option value="mddoc">Markdown 文档同步</option>
                        <option value="content">站点内容同步</option>
                    </select>
                </div>
            </div>
            <div class="layui-form-item">
                <label class="layui-form-label">同步间隔</label>
                <div class="layui-input-block">
                    <input type="number" name="sync_interval_ms" class="layui-input" min="0" max="10000" step="50" placeholder="毫秒，0 表示不等待" autocomplete="off">
                </div>
            </div>
            <div class="connector-task-hint">每处理完一篇需要同步的文档后等待指定毫秒数，用于降低向量模型请求频率，避免因请求过快被拒绝；0 表示不等待，范围 0~10000。未变化被跳过的文档不等待。</div>
        </form>
        <div class="sync-settings-actions">
            <button type="button" class="layui-btn layui-btn-primary layui-btn-sm sync-settings-cancel">关闭</button>
            <button type="button" class="layui-btn layui-btn-normal layui-btn-sm sync-settings-save" data-permission="cmspro.knowledge.settings.manage">保存</button>
        </div>
    </div>
</div>

@if($hasGroups && $canManage)
<div class="save-bar">
    <div class="button-container">
        <button type="button" class="layui-btn layui-btn-normal layui-btn-sm" id="saveBtn" data-permission="cmspro.knowledge.settings.manage">
            <i class="layui-icon layui-icon-ok"></i> 保存设置
        </button>
    </div>
</div>
@endif

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['form', 'layer', 'jquery', 'element'], function () {
    var form = layui.form, layer = layui.layer, $ = layui.jquery, element = layui.element;
    $.ajaxSetup({
        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
        statusCode: {
            401: function () {
                layer.msg('登录已过期，请重新登录', { icon: 2, time: 1500 }, function () {
                    var redirect = encodeURIComponent(window.location.pathname + window.location.search);
                    window.location.href = '/admin/login?redirect=' + redirect;
                });
            }
        }
    });

    form.render();

    function toggleConnectorDailyTime(prefix) {
        var frequency = parseInt($('#' + prefix + 'Frequency').val(), 10) || 0;
        $('#' + prefix + 'DailyTimeRow').toggle(frequency === 1440);
    }
    toggleConnectorDailyTime('connector');
    toggleConnectorDailyTime('contentConnector');
    form.on('select(connectorFrequencySelect)', function () { toggleConnectorDailyTime('connector'); });
    form.on('select(contentConnectorFrequencySelect)', function () { toggleConnectorDailyTime('contentConnector'); });

    var extensionTabIndex = {{ $hasGroups ? count($groupList) : 1 }};
    element.on('tab(settingsTab)', function (data) {
        $('.save-bar').toggle(data.index !== extensionTabIndex);
    });

    $(document).on('mouseenter', '.field-tips', function () {
        var $icon = $(this);
        layer.tips($icon.attr('data-tips'), $icon, { tips: [1, '#5f5f5f'], time: 8000, maxWidth: 320 });
    });
    $(document).on('mouseleave', '.field-tips', function () {
        layer.closeAll('tips');
    });

    function apiError(xhr) {
        if (xhr.status === 401) { return; }
        var res = xhr.responseJSON || {};
        var msg = res.message || '请求失败';
        if (res.data && typeof res.data === 'object' && !Array.isArray(res.data)) {
            var keys = Object.keys(res.data);
            if (keys.length) {
                var v = res.data[keys[0]];
                msg = Array.isArray(v) ? v[0] : v;
            }
        }
        layer.msg(msg, { icon: 2, time: 2500 });
    }

    $('#saveBtn').on('click', function () {
        var configs = {};
        $('[data-config]').each(function () {
            var $el = $(this);
            var name = $el.data('config');
            var type = $el.data('type');
            if (type === 'switch') {
                configs[name] = $el.prop('checked') ? '1' : '0';
            } else {
                configs[name] = String($el.val() === null || $el.val() === undefined ? '' : $el.val());
            }
        });

        var $btn = $(this);
        if ($btn.hasClass('layui-btn-disabled')) { return; }
        $btn.addClass('layui-btn-disabled');
        var loading = layer.load(2);
        $.ajax({
            url: '/api/admin/cmspro/knowledge/settings/save',
            type: 'POST',
            dataType: 'json',
            contentType: 'application/json',
            data: JSON.stringify({ configs: configs }),
            complete: function () { layer.close(loading); $btn.removeClass('layui-btn-disabled'); },
            success: function (res) {
                if (res.code === 0) {
                    layer.msg(res.message || '设置已保存', { icon: 1, time: 1500 });
                } else {
                    layer.msg(res.message || '保存失败', { icon: 2, time: 2500 });
                }
            },
            error: apiError
        });
    });

    // ── 拓展功能：Markdown 文档连接器 / 站点内容连接器 ────────────
    function applyConnectorSummary(prefix, summary) {
        if (!summary || typeof summary !== 'object') { return; }
        if (summary.last_sync_at) {
            $('#' + prefix + 'LastSync').text(summary.last_sync_at);
        }
        if (summary.last_sync_status_label) {
            $('#' + prefix + 'LastStatus').text(summary.last_sync_status_label);
        }
        if (summary.last_sync_message !== undefined) {
            $('#' + prefix + 'Message').text(summary.last_sync_message || '—');
        }
        var stats = summary.last_stats || {};
        $('#' + prefix + 'StatsDetail').text(
            '新增 ' + (stats.created || 0)
            + ' · 更新 ' + (stats.updated || 0)
            + ' · 跳过 ' + (stats.skipped || 0)
            + ' · 源缺失 ' + (stats.missing || 0)
            + ' · 失败 ' + (stats.failed || 0)
        );
    }

    function applyConnectorProgress(prefix, progress) {
        var offset = parseInt(progress.offset || 0, 10);
        var total = parseInt(progress.total || 0, 10);
        var percent = Math.max(0, Math.min(100, parseInt(progress.percent || 0, 10)));
        $('#' + prefix + 'ProgressBox').show();
        $('#' + prefix + 'ProgressBar').css('width', percent + '%').attr('lay-percent', percent + '%');
        $('#' + prefix + 'ProgressPercent').text(percent + '%');
        $('#' + prefix + 'ProgressLabel').text(progress.done ? '同步完成' : ('正在同步 ' + offset + ' / ' + total));
        var stats = progress.stats || {};
        $('#' + prefix + 'StatsDetail').text(
            '新增 ' + (stats.created || 0)
            + ' · 更新 ' + (stats.updated || 0)
            + ' · 跳过 ' + (stats.skipped || 0)
            + ' · 源缺失 ' + (stats.missing || 0)
            + ' · 失败 ' + (stats.failed || 0)
        );
    }

    function createConnectorSync(prefix, baseUrl) {
        var syncing = false;
        function stop() {
            syncing = false;
            $('#' + prefix + 'SyncBtn').removeClass('layui-btn-disabled');
        }
        function run() {
            if (syncing) { return; }
            syncing = true;
            $('#' + prefix + 'SyncBtn').addClass('layui-btn-disabled');
            $('#' + prefix + 'ProgressBox').show();
            $('#' + prefix + 'ProgressLabel').text('正在准备同步...');
            $('#' + prefix + 'ProgressPercent').text('0%');
            $('#' + prefix + 'ProgressBar').css('width', '0%').attr('lay-percent', '0%');

            function next() {
                $.ajax({
                    url: baseUrl + '/sync',
                    type: 'POST',
                    dataType: 'json',
                    contentType: 'application/json',
                    data: '{}',
                    success: function (res) {
                        if (!res || res.code !== 0) {
                            layer.msg((res && res.message) || '同步失败', { icon: 2, time: 2500 });
                            stop();
                            return;
                        }
                        var data = res.data || {};
                        applyConnectorSummary(prefix, data.connector || {});
                        applyConnectorProgress(prefix, data.progress || {});
                        if (data.progress && data.progress.done) {
                            var status = (data.connector && data.connector.last_sync_status) || '';
                            layer.msg(res.message || '同步完成', { icon: status === 'success' ? 1 : 2, time: 2500 });
                            stop();
                            return;
                        }
                        next();
                    },
                    error: function (xhr) {
                        apiError(xhr);
                        stop();
                    }
                });
            }

            next();
        }
        return { run: run, isSyncing: function () { return syncing; } };
    }

    var markdownConnector = createConnectorSync('connector', '/api/admin/cmspro/knowledge/connectors/mddoc');
    var contentConnector = createConnectorSync('contentConnector', '/api/admin/cmspro/knowledge/connectors/content');

    $('#connectorSyncBtn').on('click', function () {
        if ($(this).hasClass('layui-btn-disabled') || markdownConnector.isSyncing()) { return; }
        markdownConnector.run();
    });

    $('#contentConnectorSyncBtn').on('click', function () {
        if ($(this).hasClass('layui-btn-disabled') || contentConnector.isSyncing()) { return; }
        contentConnector.run();
    });

    function bindConnectorSave(btnId, prefix, baseUrl) {
        $(btnId).on('click', function () {
            var $btn = $(this);
            if ($btn.hasClass('layui-btn-disabled')) { return; }

            var $section = $btn.closest('.connector-pane');
            var rules = [];
            $section.find('[data-rule-path]').each(function () {
                rules.push({
                    source_path: String($(this).attr('data-rule-path') || ''),
                    kb_id: parseInt($(this).val(), 10) || 0
                });
            });
            var hour = String($section.find('select[name="sync_hour"]').val() || '00');
            var minute = String($section.find('select[name="sync_minute"]').val() || '00');
            var payload = {
                sync_frequency: parseInt($section.find('select[name="sync_frequency"]').val(), 10) || 0,
                sync_time: hour + ':' + minute,
                rules: rules
            };

            $btn.addClass('layui-btn-disabled');
            var loading = layer.load(2);
            $.ajax({
                url: baseUrl + '/config',
                type: 'POST',
                dataType: 'json',
                contentType: 'application/json',
                data: JSON.stringify(payload),
                complete: function () { layer.close(loading); $btn.removeClass('layui-btn-disabled'); },
                success: function (res) {
                    if (res.code === 0) {
                        if (res.data && res.data.connector) {
                            applyConnectorSummary(prefix, res.data.connector);
                        }
                        layer.msg(res.message || '连接器配置已保存', { icon: 1, time: 1500 });
                    } else {
                        layer.msg(res.message || '保存失败', { icon: 2, time: 2500 });
                    }
                },
                error: apiError
            });
        });
    }

    bindConnectorSave('#connectorSaveBtn', 'connector', '/api/admin/cmspro/knowledge/connectors/mddoc');
    bindConnectorSave('#contentConnectorSaveBtn', 'contentConnector', '/api/admin/cmspro/knowledge/connectors/content');

    // ── 拓展功能：定时任务注册到任务管理 ────────────────────────
    var taskmgrInstalled = @json($taskmgrInstalled);
    var taskCanManage = @json($canManage);

    function escapeTaskHtml(value) {
        return String(value === null || value === undefined ? '' : value).replace(/[&<>"']/g, function (ch) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[ch];
        });
    }

    function bindConnectorTask(prefix, baseUrl) {
        if (!taskmgrInstalled) { return; }

        var $info = $('#' + prefix + 'TaskInfo');
        var $btn = $('#' + prefix + 'RegisterTaskBtn');
        var registered = false;

        function setTaskBtn(text, icon) {
            $btn.html('<i class="layui-icon ' + icon + '"></i> ' + text);
            if (taskCanManage) {
                $btn.removeClass('layui-btn-disabled').prop('disabled', false);
            } else {
                $btn.addClass('layui-btn-disabled').prop('disabled', true);
            }
        }

        function renderTaskStatus(data) {
            var task = data && data.task ? data.task : null;
            registered = !!(data && data.registered && task);
            if (registered) {
                var statusHtml = Number(task.status) === 1
                    ? '<span style="color:#16b777;">已启用</span>'
                    : '<span style="color:#ff5722;">已禁用</span>';
                var info = '已注册到任务管理（任务ID：' + escapeTaskHtml(task.id) + '），状态：' + statusHtml
                    + '，执行周期：<span class="connector-task-code">' + escapeTaskHtml(task.cron_expression) + '</span>';
                if (task.next_run_at) { info += '，下次执行：' + escapeTaskHtml(task.next_run_at); }
                if (task.last_run_at) { info += '，上次执行：' + escapeTaskHtml(task.last_run_at); }
                info += '。再次点击将按当前保存的自动同步频率与执行时间更新执行周期。';
                $info.html(info);
                setTaskBtn('更新任务注册', 'layui-icon-ok');
            } else {
                $info.text('未注册。点击下方按钮将当前保存的自动同步频率注册到「任务管理」（每天按所选执行时间），已注册则按当前频率与时间更新执行周期。');
                setTaskBtn('一键注册到任务管理', 'layui-icon-add-1');
            }
        }

        function loadTaskStatus() {
            $.ajax({
                url: baseUrl + '/task',
                type: 'GET',
                dataType: 'json',
                success: function (res) {
                    if (res && res.code === 0) {
                        renderTaskStatus(res.data || {});
                    } else {
                        $info.text((res && res.message) || '查询任务注册状态失败');
                    }
                },
                error: function () {
                    $info.text('查询任务注册状态失败，请刷新页面重试。');
                }
            });
        }

        $btn.on('click', function () {
            if ($btn.hasClass('layui-btn-disabled') || $btn.prop('disabled')) { return; }
            $btn.addClass('layui-btn-disabled').prop('disabled', true).html('<i class="layui-icon layui-icon-loading layui-anim layui-anim-rotate layui-anim-loop"></i> 注册中...');
            $.ajax({
                url: baseUrl + '/task/register',
                type: 'POST',
                dataType: 'json',
                contentType: 'application/json',
                data: '{}',
                success: function (res) {
                    if (res && res.code === 0) {
                        layer.msg(res.message || '定时任务注册成功', { icon: 1, time: 2500 });
                        loadTaskStatus();
                    } else {
                        layer.msg((res && res.message) || '注册失败', { icon: 2, time: 3000 });
                        setTaskBtn(registered ? '更新任务注册' : '一键注册到任务管理', registered ? 'layui-icon-ok' : 'layui-icon-add-1');
                    }
                },
                error: function (xhr) {
                    apiError(xhr);
                    setTaskBtn(registered ? '更新任务注册' : '一键注册到任务管理', registered ? 'layui-icon-ok' : 'layui-icon-add-1');
                }
            });
        });

        loadTaskStatus();
    }

    bindConnectorTask('connector', '/api/admin/cmspro/knowledge/connectors/mddoc');
    bindConnectorTask('contentConnector', '/api/admin/cmspro/knowledge/connectors/content');

    // ── 拓展功能：同步设置（请求间隔限流） ──────────────────────
    var syncSettingsBase = {
        mddoc: '/api/admin/cmspro/knowledge/connectors/mddoc',
        content: '/api/admin/cmspro/knowledge/connectors/content'
    };
    var syncSettingsLayerBody = null;
    var syncSettingsSource = 'mddoc';

    function loadSyncSettings(source) {
        if (!syncSettingsLayerBody) { return; }
        syncSettingsSource = source;
        var $input = syncSettingsLayerBody.find('input[name="sync_interval_ms"]');
        $input.val(0);
        $.ajax({
            url: syncSettingsBase[source] + '/sync-settings',
            type: 'GET',
            dataType: 'json',
            success: function (res) {
                if (res && res.code === 0) {
                    $input.val(parseInt(res.data && res.data.sync_interval_ms, 10) || 0);
                } else {
                    layer.msg((res && res.message) || '读取同步设置失败', { icon: 2, time: 2500 });
                }
            },
            error: function () {
                layer.msg('读取同步设置失败，请稍后重试', { icon: 2, time: 2500 });
            }
        });
    }

    $('#syncSettingsBtn').on('click', function () {
        if ($(this).hasClass('layui-btn-disabled') || $(this).prop('disabled')) { return; }

        var activeIndex = $('.extension-tabs > .layui-tab-title > li.layui-this').index();
        var initialSource = activeIndex === 1 ? 'content' : 'mddoc';
        syncSettingsSource = initialSource;

        layer.open({
            type: 1,
            title: '同步设置',
            area: ['460px', 'auto'],
            shade: [0.5, '#000'],
            shadeClose: 0,
            closeBtn: 1,
            content: $('#syncSettingsDialog').html(),
            success: function (layero, index) {
                syncSettingsLayerBody = $(layero).find('.sync-settings-body');
                var $body = syncSettingsLayerBody;
                $body.find('form.sync-settings-form').addClass('layui-form');
                $body.find('select[name="sync_source"]').val(initialSource);
                form.render('select', 'syncSettingsForm');
                if (!taskCanManage) {
                    $body.find('input[name="sync_interval_ms"]').prop('disabled', true);
                    $body.find('.sync-settings-save').addClass('layui-btn-disabled').prop('disabled', true);
                }
                loadSyncSettings(initialSource);

                $body.find('.sync-settings-cancel').on('click', function () {
                    layer.close(index);
                });
                $body.find('.sync-settings-save').on('click', function () {
                    var $saveBtn = $(this);
                    if ($saveBtn.hasClass('layui-btn-disabled') || $saveBtn.prop('disabled')) { return; }

                    var raw = $body.find('input[name="sync_interval_ms"]').val();
                    var interval = Number(raw);
                    if (raw === '' || !Number.isInteger(interval) || interval < 0 || interval > 10000) {
                        layer.msg('同步间隔应为 0~10000 的整数（毫秒）', { icon: 2, time: 2500 });
                        return;
                    }

                    $saveBtn.addClass('layui-btn-disabled').prop('disabled', true);
                    $.ajax({
                        url: syncSettingsBase[syncSettingsSource] + '/sync-settings',
                        type: 'POST',
                        dataType: 'json',
                        contentType: 'application/json',
                        data: JSON.stringify({ sync_interval_ms: interval }),
                        success: function (res) {
                            if (res && res.code === 0) {
                                layer.msg(res.message || '同步规则已保存', { icon: 1, time: 1500 });
                                layer.close(index);
                            } else {
                                layer.msg((res && res.message) || '保存失败', { icon: 2, time: 2500 });
                                $saveBtn.removeClass('layui-btn-disabled').prop('disabled', false);
                            }
                        },
                        error: function (xhr) {
                            apiError(xhr);
                            $saveBtn.removeClass('layui-btn-disabled').prop('disabled', false);
                        }
                    });
                });
            },
            end: function () {
                syncSettingsLayerBody = null;
            }
        });
    });

    form.on('select(syncSettingsSource)', function (data) {
        if (syncSettingsLayerBody) {
            loadSyncSettings(data.value);
        }
    });
});
</script>
</body>
</html>
