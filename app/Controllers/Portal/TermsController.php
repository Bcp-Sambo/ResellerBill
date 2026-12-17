<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Controllers\Portal;

use ResellerBill\Core\Request;
use ResellerBill\Core\Response;

/** Public page that shows the owner's terms and conditions. */
final class TermsController extends BaseController
{
    public function show(Request $r): Response
    {
        $terms = trim((string) $this->app->settings()->get('invoice_terms', ''));
        if ($terms === '') {
            return Response::html('Page not found', 404);
        }
        return $this->page($r, 'portal/terms', ['terms' => $terms], 'terms', 'Terms and conditions');
    }
}
