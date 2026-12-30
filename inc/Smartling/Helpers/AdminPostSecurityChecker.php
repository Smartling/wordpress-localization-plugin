<?php

namespace Smartling\Helpers;

/**
 * Shared nonce + capability check for admin_post_* handlers and admin page actions. WordPress runs
 * admin_post_<action> for any logged-in user, so every handler has to check access by itself.
 * For wp_ajax_* handlers see AjaxSecurityChecker instead.
 */
class AdminPostSecurityChecker
{
    use LoggerSafeTrait;

    public function __construct(
        private NonceVerifier $nonceVerifier,
        private WordpressFunctionProxyHelper $wpProxy,
    ) {
    }

    /**
     * Ends the request with a 403 error page if the current user may not run the action.
     *
     * @return bool Whether the request is authorized. When false, an error response has already been sent.
     */
    public function enforce(string $nonceAction, string $capability, string $nonceField = '_wpnonce'): bool
    {
        if (!$this->nonceVerifier->verify($_REQUEST[$nonceField] ?? null, $nonceAction)) {
            $this->getLogger()->warning(sprintf(
                'Invalid nonce for action "%s" from userId=%d',
                $nonceAction,
                $this->wpProxy->get_current_user_id(),
            ));
            $this->wpProxy->wp_die('The link you followed has expired. Please go back, reload the page and try again.', 'Forbidden', ['response' => 403]);

            return false;
        }

        if (!$this->wpProxy->current_user_can($capability)) {
            $this->getLogger()->warning(sprintf(
                'User %d lacks capability "%s" for action "%s"',
                $this->wpProxy->get_current_user_id(),
                $capability,
                $nonceAction,
            ));
            $this->wpProxy->wp_die('Insufficient permissions', 'Forbidden', ['response' => 403]);

            return false;
        }

        return true;
    }
}
