<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Core;

final class View
{
    /** @var array<string, callable> values every template can use, computed only when a page is rendered */
    private array $lazy = [];

    public function __construct(private string $dir) {}

    public function shareLazy(string $key, callable $fn): void
    {
        $this->lazy[$key] = $fn;
    }

    /** Renders views/<template>.php. With $layout, the result is passed to that layout as $content. */
    public function render(string $template, array $data = [], ?string $layout = null): string
    {
        $html = $this->capture($template, $data);
        return $layout === null ? $html : $this->capture($layout, $data + ['content' => $html]);
    }

    /** Echo a partial from inside a template: <?php $this->include("partials/logo") ?> */
    public function include(string $template, array $data = []): void
    {
        echo $this->capture($template, $data);
    }

    private function capture(string $template, array $data): string
    {
        $file = $this->dir . '/' . $template . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException("View not found: $template");
        }
        foreach ($this->lazy as $k => $fn) {
            if (!array_key_exists($k, $data)) {
                $data[$k] = $fn();
            }
        }
        extract($data, EXTR_SKIP);
        ob_start();
        try {
            require $file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }
}
