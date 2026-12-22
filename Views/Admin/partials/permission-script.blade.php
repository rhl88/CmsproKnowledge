<script>
// 当前用户权限列表（超管为 ['*']），供页面按钮权限控制
window.CMSPRO_PERMISSIONS = @json(auth('admin')->user() ? (auth('admin')->user()->isSuperAdmin() ? ['*'] : auth('admin')->user()->getAllPermissions()) : []);
window.hasPermission = function (code) {
    if (!code) return true;
    if (window.CMSPRO_PERMISSIONS.indexOf('*') !== -1) return true;
    return window.CMSPRO_PERMISSIONS.indexOf(code) !== -1;
};
// 隐藏当前用户无权限的按钮（容器内所有 [data-permission]）
window.hidePermButtons = function (container) {
    var $ = window.jQuery || (window.layui && window.layui.jquery);
    if (!$) return;
    var $root = container ? $(container) : $(document);
    $root.find('[data-permission]').each(function () {
        if (!window.hasPermission($(this).attr('data-permission'))) {
            $(this).hide();
        }
    });
};
// 表格空状态：48px 大图标 + 提示文字
window.applyEmptyState = function () {
    var $ = window.jQuery || (window.layui && window.layui.jquery);
    if (!$) return;
    $('.layui-table-view .layui-none').each(function () {
        var $el = $(this);
        if ($el.data('empty-state')) return;
        $el.data('empty-state', 1).html('<i class="layui-icon layui-icon-template-1" style="display:block;font-size:48px;color:#5f5f5f;margin-bottom:10px;"></i>暂无数据');
    });
};
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { window.hidePermButtons(document); });
} else {
    window.hidePermButtons(document);
}
</script>