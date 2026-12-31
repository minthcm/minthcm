<?php

require_once __DIR__ . '/PDFTemplateSecurityPolicy.php';

/**
 * Renders a user-editable PDF template string through Smarty in a sandbox.
 *
 * Apart from enabling PDFTemplateSecurityPolicy, the sandbox closes the ways Smarty lets code past
 * a security policy:
 *  - compiled templates are cached by source hash, not by policy -- a separate compile_id keeps
 *    templates compiled earlier without the policy from being reused;
 *  - tag compilers are cached in a static, process-wide array and the policy is only consulted when
 *    a tag compiler is first loaded -- the cache is reset before and after the sandboxed compilation;
 *  - plugins, objects and classes registered on the Smarty instance are not checked by the policy at
 *    all -- the ones the policy does not allow are unregistered;
 *  - object variables give method access (e.g. a bean's db connection) -- only scalars and arrays of
 *    scalars are assigned;
 *  - variables assigned outside the renderer (earlier assigns, Sugar_Smarty::fetch() adding the whole
 *    config) are readable from the template -- only the given variables are visible.
 *
 * Template errors (including security violations) are thrown as SmartyException.
 */
class PDFTemplateRenderer
{
    const COMPILE_ID = 'pdf_sandbox';

    /**
     * @param Smarty $smarty   fresh instance, dedicated to this render -- it is reconfigured
     * @param string $template template source
     * @param array  $variables template variables, name => value
     * @return string
     * @throws SmartyException
     */
    public function render(Smarty $smarty, string $template, array $variables): string
    {
        $smarty->enableSecurity(PDFTemplateSecurityPolicy::class);
        $smarty->setCompileId(self::COMPILE_ID);
        $smarty->setTemplateDir([]);
        $this->removeUntrustedRegistrations($smarty);

        $smarty->clearAllAssign();
        foreach ($variables as $name => $value) {
            $smarty->assign($name, $this->sanitizeValue($value));
        }

        Smarty_Internal_TemplateCompilerBase::$_tag_objects = [];
        try {
            // Fetched through the template object, not Smarty::fetch() -- subclasses override fetch() to
            // assign more variables (Sugar_Smarty adds APP_CONFIG with the db password).
            return $smarty->createTemplate('string:' . $template, null, self::COMPILE_ID, $smarty)->fetch();
        } finally {
            Smarty_Internal_TemplateCompilerBase::$_tag_objects = [];
        }
    }

    protected function removeUntrustedRegistrations(Smarty $smarty): void
    {
        $policy = $smarty->security_policy;
        foreach ($smarty->registered_plugins as $type => $plugins) {
            $allowed = Smarty::PLUGIN_MODIFIER === $type ? $policy->allowed_modifiers : [];
            foreach (array_keys($plugins) as $name) {
                if (!in_array($name, $allowed, true)) {
                    $smarty->unregisterPlugin($type, $name);
                }
            }
        }
        $smarty->registered_objects = [];
        $smarty->registered_classes = [];
        $smarty->default_plugin_handler_func = null;
    }

    protected function sanitizeValue($value)
    {
        if (is_array($value)) {
            return array_map([$this, 'sanitizeValue'], $value);
        }
        return is_scalar($value) ? $value : null;
    }
}
