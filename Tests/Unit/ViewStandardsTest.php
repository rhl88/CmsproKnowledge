<?php

namespace App\Apps\CmsproKnowledge\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * 视图规范静态检查（防回归）
 *
 * 对应验收项：U10 / U24 / U40 / U42 / U62 / I2 / I5 / I18 / I22-I26 / C24。
 */
class ViewStandardsTest extends TestCase
{
    private function views(): array
    {
        $root = dirname(__DIR__, 2) . '/Views/Admin';
        $files = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));
        foreach ($it as $file) {
            if ($file->isFile() && substr($file->getFilename(), -10) === '.blade.php' && strpos($file->getPathname(), DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR) === false) {
                $files[substr($file->getPathname(), strlen($root) + 1)] = (string) file_get_contents($file->getPathname());
            }
        }
        ksort($files);

        return $files;
    }

    public function test_全部视图具备权限脚本登录过期处理与减少动效(): void
    {
        $views = $this->views();
        $this->assertCount(7, $views);

        foreach ($views as $name => $content) {
            $this->assertStringContainsString('permission-script', $content, $name . ' 缺少 permission-script 引入');
            $this->assertStringContainsString('401: function', $content, $name . ' 缺少 401 statusCode 处理');
            $this->assertStringContainsString('if (xhr.status === 401) { return; }', $content, $name . ' apiError 缺少 401 提前返回');
            $this->assertStringContainsString('prefers-reduced-motion', $content, $name . ' 缺少 prefers-reduced-motion');
        }
    }

    public function test_颜色仅使用语义色板且不覆盖表单默认尺寸(): void
    {
        $allowed = ['#fff', '#ffffff', '#000', '#000000', '#1e9fff', '#16b777', '#ff5722', '#ffb800', '#5f5f5f', '#e6e6e6', '#f5f5f5'];
        foreach ($this->views() as $name => $content) {
            preg_match_all('/#[0-9a-fA-F]{3,6}\b/', $content, $m);
            foreach ($m[0] as $color) {
                $this->assertContains(strtolower($color), $allowed, $name . ' 使用了色板外颜色 ' . $color);
            }
            $this->assertDoesNotMatchRegularExpression('/\.layui-form-label[^}]*width/', $content, $name . ' 覆盖了 layui-form-label 宽度');
            $this->assertDoesNotMatchRegularExpression('/\.layui-input-block[^}]*margin-left/', $content, $name . ' 覆盖了 layui-input-block 左边距');
        }
    }

    public function test_弹窗配置符合规范(): void
    {
        foreach ($this->views() as $name => $content) {
            $opens = preg_match_all('/layer\.open\(/', $content);
            if ($opens === 0) {
                continue;
            }
            $this->assertSame($opens, preg_match_all("/shade: \[0\.5, '#000'\]/", $content), $name . ' layer.open shade 配置不一致');
            $this->assertSame($opens, preg_match_all('/shadeClose: 0/', $content), $name . ' layer.open shadeClose 配置不一致');
            $this->assertSame($opens, preg_match_all('/closeBtn: 1/', $content), $name . ' layer.open closeBtn 配置不一致');
            if (strpos($content, 'window.reloadList') !== false) {
                $this->assertSame($opens, preg_match_all('/end: function/', $content), $name . ' 列表页 layer.open 缺少 end 回调');
            }
        }
    }

    public function test_提示图标符合U62规范(): void
    {
        $tipsViews = 0;
        foreach ($this->views() as $name => $content) {
            $this->assertStringNotContainsString('ext-tip', $content, $name . ' 残留 ext-tip');
            $this->assertDoesNotMatchRegularExpression('/data-tip="/', $content, $name . ' 残留 data-tip 属性');
            if (strpos($content, 'field-tips') !== false) {
                $tipsViews++;
                $this->assertStringContainsString('layui-icon-tips field-tips', $content, $name . ' 提示图标结构不符合规范');
                $this->assertStringContainsString('data-tips="', $content, $name . ' 缺少 data-tips 属性');
                $this->assertStringContainsString('maxWidth: 320', $content, $name . ' layer.tips 缺少 maxWidth: 320');
                $this->assertStringContainsString("layer.closeAll('tips')", $content, $name . ' 缺少关闭 tips 处理');
            }
        }
        $this->assertSame(5, $tipsViews, '带字段说明的视图数量异常');
    }

    public function test_全部下拉菜单使用layui渲染(): void
    {
        $views = $this->views();
        $selectViews = 0;
        foreach ($views as $name => $content) {
            if (strpos($content, '<select') !== false) {
                $selectViews++;
                $this->assertMatchesRegularExpression(
                    '/form\.render\(\s*([\'"]select[\'"]|\)|null)/',
                    $content,
                    $name . ' 含 <select> 但缺少 form.render 渲染'
                );
                preg_match_all('/<select\b[^>]*>/i', $content, $tags);
                foreach ($tags[0] as $tag) {
                    $this->assertStringNotContainsString('lay-ignore', $tag, $name . ' 下拉菜单被 lay-ignore 跳过 Layui 渲染');
                }
            }
            if (strpos($content, "\$('#resetBtn').on('click'") !== false) {
                $this->assertGreaterThanOrEqual(
                    2,
                    preg_match_all('/form\.render\(\'select\'\)/', $content),
                    $name . ' 重置筛选后未重新渲染 Layui 下拉菜单'
                );
            }
        }
        $this->assertSame(7, $selectViews, '含 <select> 的视图数量异常');
    }

    public function test_列表页表格与弹窗规范(): void
    {
        $views = $this->views();

        foreach (['bases' . DIRECTORY_SEPARATOR . 'index.blade.php', 'documents' . DIRECTORY_SEPARATOR . 'index.blade.php'] as $name) {
            $content = $views[$name];
            $this->assertStringContainsString('skin: false', $content, $name . ' 缺少 skin: false');
            $this->assertStringContainsString("request: { pageName: 'page', limitName: 'per_page' }", $content, $name . ' 缺少分页请求参数配置');
            $this->assertStringContainsString('parseData: function (res)', $content, $name . ' 缺少 parseData');
            $this->assertStringContainsString('window.hidePermButtons', $content, $name . ' 缺少按钮权限处理');
            $this->assertStringContainsString('window.applyEmptyState', $content, $name . ' 缺少空状态处理');
        }

        $docs = $views['documents' . DIRECTORY_SEPARATOR . 'upload.blade.php'];
        $this->assertStringContainsString('upload.render(', $docs, '上传文档页必须使用 layui upload 组件');
        $this->assertStringContainsString('multiple: true', $docs, '上传文档页必须支持多文件选择');
        $this->assertStringContainsString('allDone:', $docs, '上传文档页必须处理多文件上传完成回调');
        $this->assertStringNotContainsString('<input type="file"', $docs, '上传文档页禁止直接使用原生文件输入框');
    }

    public function test_应用图标与manifest符合规范(): void
    {
        $root = dirname(__DIR__, 2);
        $this->assertFileExists($root . '/icon.svg');
        $this->assertStringContainsString('<svg', (string) file_get_contents($root . '/icon.svg'));

        $manifest = json_decode((string) file_get_contents($root . '/manifest.json'), true);
        $this->assertIsArray($manifest);
        $this->assertSame('cmspro.knowledge', $manifest['id']);
        $this->assertLessThanOrEqual(230, mb_strlen((string) $manifest['description']));
        $this->assertLessThanOrEqual(100, mb_strlen((string) $manifest['name']));
        $this->assertLessThanOrEqual(20, mb_strlen((string) $manifest['version']));

        $codes = [];
        foreach ($manifest['permissions'] as $permission) {
            $this->assertLessThanOrEqual(100, mb_strlen((string) $permission['code']));
            $codes[] = $permission['code'];
        }
        $this->assertSame(count($codes), count(array_unique($codes)), '权限码存在重复');

        foreach ($manifest['menus'] as $menu) {
            $this->assertLessThanOrEqual(50, mb_strlen((string) $menu['title']));
            foreach (($menu['children'] ?? []) as $child) {
                $this->assertLessThanOrEqual(50, mb_strlen((string) $child['title']));
            }
        }

        foreach ($manifest['config_groups'] as $group) {
            $this->assertLessThanOrEqual(50, mb_strlen((string) $group['title']));
            foreach ($group['items'] as $item) {
                $this->assertLessThanOrEqual(50, mb_strlen((string) $item['title']));
                $this->assertLessThanOrEqual(255, mb_strlen((string) $item['tips']));
            }
        }
    }
}