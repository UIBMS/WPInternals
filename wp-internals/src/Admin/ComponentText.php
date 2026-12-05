<?php
namespace UIBMS\WPInternals\Admin;
if(!defined('ABSPATH'))exit;

final class ComponentText
{
    const TITLES=array('components.plugins'=>'Plugins','components.special'=>'Must-use & drop-ins','components.themes'=>'Themes',
        'components.requirements'=>'Compatibility','components.dependencies'=>'Dependencies','components.vulnerabilities'=>'Vulnerabilities','components.updates'=>'Updates',
        'components.files'=>'File inventory','components.ownership'=>'Ownership');
    public static function title(string $id): string {return __(self::TITLES[$id]??'Component diagnostics','wp-internals');}
    public static function description(array $f): string
    {
        $messages=array('components_observed'=>'Recorded within the bounded component observation. This is not a security or performance assessment.',
            'components_partial'=>'Some evidence is incomplete or unverified. Missing data is not a healthy result.',
            'components_attention'=>'An observed component condition needs attention. Review the recorded evidence; other observations may be incomplete.',
            'budget_exhausted'=>'The diagnostic budget was reached before this check could be verified.',
            'prerequisite_unavailable'=>'Required authority or an observation prerequisite is unavailable.',
            'check_failed'=>'The component check could not be verified.');
        return __($messages[$f['code']]??'No verified conclusion is available for this component check.','wp-internals');
    }
    public static function explanation(string $id): string
    {
        $map=array(
            'components.plugins'=>'Installed regular plugin headers and current-site/network activation references. Active configuration is not proof of execution; inactive is not proof of disuse.',
            'components.themes'=>'Installed theme headers, current stylesheet/template and observed block-template metadata. Shared or missing roots may prevent a complete observation.',
            'components.special'=>'Must-use loader files and recognized native drop-ins. Presence alone does not establish execution or cache health.',
            'components.requirements'=>'Declared minimum WordPress and PHP versions in this execution context. Tested up to is an advisory, not a hard maximum.',
            'components.dependencies'=>'Declared Requires Plugins headers and bounded local slug matching. Unresolved or ambiguous slugs remain unverified; no dependency version or optional integration is inferred. At most 20 issue rows are retained.',
            'components.updates'=>'Existing cached update metadata only, with a 24-hour freshness window. No refresh or vendor request. Auto-update selections are stored preferences, not effective policy or guaranteed execution.',
            'components.files'=>'One selected component, metadata only, up to 2,000 visited entries, 256 directories and depth 12. Logical bytes are not disk allocation, quota or performance cost. Links are not followed.',
            'components.ownership'=>'Verify an unambiguous supported local root for one retained component identity. This is not attribution of runtime behavior or frontend performance.'
        );
        return __($map[$id]??'Recorded component evidence only.','wp-internals');
    }
    public static function state(string $v): string
    {
        return __(array('active'=>'Active on current site','network'=>'Network-active','inactive'=>'Inactive','parent'=>'Active parent',
            'missing_reference'=>'Activation reference not verified','mu'=>'Must-use loader present','dropin'=>'Drop-in present','unknown'=>'Not verified')[$v]??'Not verified','wp-internals');
    }
    public static function issue(string $v): string
    {
        return __(array('none'=>'No additional issue recorded','unknown_parent'=>'Declared parent unverified','missing_parent'=>'Declared parent missing or unverified',
            'cache_active'=>'Native external object cache flag active','requires_wp'=>'Below declared WordPress minimum','requires_php'=>'Below declared PHP minimum',
            'requires_both'=>'Below declared WordPress and PHP minima','requirements_unknown'=>'Some declared requirements unavailable',
            'tested_older'=>'Tested-up-to declaration is older','dependency_missing'=>'Declared dependency not found in complete observed inventory',
            'dependency_inactive'=>'Declared dependency not configured active in required scope','dependency_ambiguous'=>'Dependency identity ambiguous',
            'dependency_cycle'=>'Observed declared dependency cycle','dependency_unknown'=>'Dependency not verified','ownership_unknown'=>'Root ownership unverified')[$v]??'Not verified','wp-internals');
    }
    public static function update(string $v): string
    {return __(array('reported'=>'Update reported','none_reported'=>'No update reported by fresh cache','stale'=>'Cached metadata stale','version_unverified'=>'Cache/version not verified','unknown'=>'Not verified')[$v]??'Not verified','wp-internals');}
}
