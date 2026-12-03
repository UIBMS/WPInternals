<?php

namespace UIBMS\WPInternals\Admin;

if (!defined('ABSPATH')) {
    exit;
}

final class Dashboard
{
    public static function render(array $view = array('storage' => 'uninitialized', 'findings' => array()))
    {
        // Defense in depth: no rendering through a direct callback invocation.
        if (!current_user_can(Menu::CAPABILITY)) {
            wp_die(esc_html__('You are not allowed to view WP Internals.', 'wp-internals'), '', array('response' => 403));
            return;
        }

        require_once __DIR__ . '/CoreText.php';
        require_once __DIR__ . '/DatabaseText.php';
        $findings = $view['findings'];
        $storage = $view['storage'];
        $last = $findings ? $findings[0]['measured_at'] . ' UTC' : __('No current record', 'wp-internals');
        // Statuses summarize recorded evidence, not an overall site health score.
        $labels = array(
            'healthy' => __('Healthy', 'wp-internals'),
            'information' => __('Information', 'wp-internals'),
            'optimization' => __('Optimization', 'wp-internals'),
            'warning' => __('Warning', 'wp-internals'),
            'critical' => __('Critical', 'wp-internals'),
            'restricted' => __('Restricted', 'wp-internals'),
            'not_verified' => __('Not verified', 'wp-internals'),
        );
        // These are descriptive module placeholders, not health findings.
        $areas = array(
            array(__('WordPress', 'wp-internals'), __('Understand core configuration, updates and site functionality.', 'wp-internals')),
            array(__('Database', 'wp-internals'), __('Understand database structure, storage and overhead.', 'wp-internals')),
            array(__('PHP & Upgrade Advisor', 'wp-internals'), __('Understand runtime compatibility and upgrade options.', 'wp-internals')),
            array(__('Themes & Plugins', 'wp-internals'), __('Understand installed components and their resource usage.', 'wp-internals')),
            array(__('Frontend', 'wp-internals'), __('Understand page resources, HTML, CSS and JavaScript.', 'wp-internals')),
            array(__('Optimizer', 'wp-internals'), __('Review optional, reversible improvements.', 'wp-internals')),
            array(__('Repairs', 'wp-internals'), __('Review evidence, risks and recovery options before making changes.', 'wp-internals')),
            array(__('Reports', 'wp-internals'), __('Review recorded findings and technical evidence.', 'wp-internals')),
            array(__('Settings', 'wp-internals'), __('Configure available features when they are implemented.', 'wp-internals')),
        );
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('WP Internals by UIBMS', 'wp-internals'); ?></h1>
            <div id="wpi-dashboard" class="stack" data-uibms data-theme="light" data-palette="custom" data-density="compact" data-shape="sharp" data-border="subtle" data-shadow="default" data-typography="default" data-effects="minimal" data-material="default">
                <section class="panel stack" aria-labelledby="wpi-overview-heading">
                    <header class="cluster">
                        <h2 id="wpi-overview-heading"><?php esc_html_e('Overview', 'wp-internals'); ?></h2>
                        <span class="wpi-status"><?php echo esc_html($storage === 'restricted' ? $labels['restricted'] : $labels['not_verified']); ?></span>
                    </header>
                    <p class="lead"><?php esc_html_e('Understand your WordPress site before making changes.', 'wp-internals'); ?></p>
                    <?php if (!$findings && $storage === 'uninitialized') : ?>
                        <p><?php esc_html_e('No diagnostics have been run. No current findings are recorded.', 'wp-internals'); ?></p>
                    <?php elseif (!$findings && $storage === 'ready') : ?>
                        <p><?php esc_html_e('No current findings are recorded. Earlier measurements may have expired.', 'wp-internals'); ?></p>
                    <?php elseif ($storage === 'restricted') : ?>
                        <p><?php esc_html_e('Diagnostic storage is restricted or could not be verified. No missing data is treated as a healthy result.', 'wp-internals'); ?></p>
                    <?php else : ?>
                        <p><?php esc_html_e('Recorded measurements are available below. They cover only the checks actually executed, not overall site health.', 'wp-internals'); ?></p>
                    <?php endif; ?>
                    <p><?php esc_html_e('Nothing is being scanned, optimized or repaired automatically.', 'wp-internals'); ?></p>
                    <details>
                        <summary><?php esc_html_e('Technical details', 'wp-internals'); ?></summary>
                        <p><?php esc_html_e('These versions are reported by the running software. They are not diagnostic findings or compatibility assessments.', 'wp-internals'); ?></p>
                        <dl>
                            <div>
                                <dt><?php esc_html_e('WP Internals version', 'wp-internals'); ?></dt>
                                <dd><?php echo esc_html(Menu::VERSION); ?></dd>
                            </div>
                            <div>
                                <dt><?php esc_html_e('WordPress version', 'wp-internals'); ?></dt>
                                <dd><?php echo esc_html(get_bloginfo('version')); ?></dd>
                            </div>
                            <div>
                                <dt><?php esc_html_e('PHP version', 'wp-internals'); ?></dt>
                                <dd><?php echo esc_html(PHP_VERSION); ?></dd>
                            </div>
                            <div>
                                <dt><?php esc_html_e('Latest recorded finding', 'wp-internals'); ?></dt>
                                <dd><?php echo esc_html($last); ?></dd>
                            </div>
                        </dl>
                    </details>
                </section>
                <section class="panel stack" aria-labelledby="wpi-engine-heading">
                    <h2 id="wpi-engine-heading"><?php esc_html_e('Diagnostic engine', 'wp-internals'); ?></h2>
                    <p><?php esc_html_e('Run bounded WordPress core or database checks, or record the PHP runtime version. No site settings or core files are changed.', 'wp-internals'); ?></p>
                    <?php if ($storage === 'uninitialized') : ?>
                        <p><?php esc_html_e('Your first run will initialize two dedicated database tables. Results remain local to this site.', 'wp-internals'); ?></p>
                    <?php endif; ?>
                    <?php if (isset($_GET['wpi_run']) && $_GET['wpi_run'] === 'busy') : ?>
                        <p role="status"><?php esc_html_e('Another diagnostic request is running. Please try again later.', 'wp-internals'); ?></p>
                    <?php elseif (isset($_GET['wpi_run']) && $_GET['wpi_run'] === 'restricted') : ?>
                        <p role="status"><?php esc_html_e('The requested run could not be saved. Check database permissions or storage availability.', 'wp-internals'); ?></p>
                    <?php endif; ?>
                    <form class="stack" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <input type="hidden" name="action" value="wpi_run_diagnostics">
                        <?php wp_nonce_field('wpi_run_diagnostics', 'wpi_nonce', false); ?>
                        <div class="cluster">
                            <button type="submit" name="wpi_group" value="core" class="primary"><?php esc_html_e('Run WordPress core checks', 'wp-internals'); ?></button>
                            <button type="submit" name="wpi_group" value="database"><?php esc_html_e('Run database checks', 'wp-internals'); ?></button>
                            <button type="submit" name="wpi_group" value="runtime"><?php esc_html_e('Record PHP runtime', 'wp-internals'); ?></button>
                        </div>
                        <p><?php esc_html_e('Optional integrity sample: sends only the installed WordPress version and locale as query parameters to the official WordPress.org checksum API over HTTPS. The request has a bounded timeout and compares six fixed core files. It does not send file contents.', 'wp-internals'); ?></p>
                        <div class="cluster">
                            <button type="submit" name="wpi_group" value="integrity"><?php esc_html_e('Verify core file sample', 'wp-internals'); ?></button>
                        </div>
                    </form>
                    <?php if (current_user_can('view_site_health_checks')) : ?>
                        <p><a href="<?php echo esc_url(admin_url('site-health.php')); ?>"><?php esc_html_e('Open native Site Health for active REST and loopback checks', 'wp-internals'); ?></a></p>
                    <?php endif; ?>
                    <p class="wpi-availability"><?php esc_html_e('History is limited to 500 findings and 30 days. Expired records are cleaned in bounded batches during authorized runs.', 'wp-internals'); ?></p>
                </section>
                <?php if ($findings) : ?>
                    <section class="stack" aria-labelledby="wpi-findings-heading">
                        <h2 id="wpi-findings-heading"><?php esc_html_e('Recent recorded findings', 'wp-internals'); ?></h2>
                        <?php foreach ($findings as $finding) : ?>
                            <article class="panel stack">
                                <header class="cluster">
                                    <h3><?php echo esc_html($finding['check_id'] === 'runtime.php_version' ? __('PHP runtime measurement', 'wp-internals') : (strpos($finding['check_id'], 'database.') === 0 ? DatabaseText::title($finding['check_id']) : CoreText::title($finding['check_id']))); ?></h3>
                                    <span class="wpi-status"><?php echo esc_html($labels[$finding['status']]); ?></span>
                                </header>
                                <?php if ($finding['code'] === 'runtime_version_observed' && $finding['check_id'] === 'runtime.php_version') : ?>
                                    <p><?php esc_html_e('The PHP runtime reported its version identifier. This records a fact, not an assessment of security, lifecycle or compatibility.', 'wp-internals'); ?></p>
                                    <p><?php esc_html_e('Recommendation: review compatibility and lifecycle guidance when the Upgrade Advisor is available.', 'wp-internals'); ?></p>
                                <?php elseif (strpos($finding['check_id'], 'core.') === 0 && CoreText::description($finding['code']) !== '') : ?>
                                    <p><?php echo esc_html(CoreText::description($finding['code'])); ?></p>
                                <?php elseif (strpos($finding['check_id'], 'database.') === 0 && DatabaseText::description($finding) !== '') : ?>
                                    <p><?php echo esc_html(DatabaseText::description($finding)); ?></p>
                                <?php elseif ($finding['code'] === 'budget_exhausted') : ?>
                                    <p><?php esc_html_e('The diagnostic budget was reached. This check is not verified; rerun a smaller selection when available.', 'wp-internals'); ?></p>
                                <?php elseif ($finding['status'] === 'restricted') : ?>
                                    <p><?php esc_html_e('A required capability was unavailable. Review the environment before retrying.', 'wp-internals'); ?></p>
                                <?php else : ?>
                                    <p><?php esc_html_e('This check has no verified conclusion in the current build. Review the recorded evidence below.', 'wp-internals'); ?></p>
                                <?php endif; ?>
                                <p><?php echo esc_html($finding['measured_at'] . ' UTC'); ?></p>
                                <details>
                                    <summary><?php esc_html_e('Technical evidence', 'wp-internals'); ?></summary>
                                    <dl>
                                        <?php foreach (array('check_id' => __('Check', 'wp-internals'), 'code' => __('Result code', 'wp-internals'), 'source' => __('Source', 'wp-internals'), 'scope' => __('Scope', 'wp-internals'), 'confidence' => __('Confidence', 'wp-internals'), 'evidence' => __('Measurements', 'wp-internals')) as $key => $label) : ?>
                                            <div>
                                                <dt><?php echo esc_html($label); ?></dt>
                                                <dd><?php echo esc_html($finding[$key]); ?></dd>
                                            </div>
                                        <?php endforeach; ?>
                                    </dl>
                                </details>
                            </article>
                        <?php endforeach; ?>
                    </section>
                <?php endif; ?>
                <section class="stack" aria-labelledby="wpi-areas-heading">
                    <h2 id="wpi-areas-heading"><?php esc_html_e('Diagnostic and optimization areas', 'wp-internals'); ?></h2>
                    <p><?php esc_html_e('WordPress core and database checks are available above. The other areas describe planned capabilities.', 'wp-internals'); ?></p>
                    <div class="grid">
                        <?php foreach ($areas as $index => $area) : ?>
                            <article class="panel stack">
                                <h3><?php echo esc_html($area[0]); ?></h3>
                                <p><?php echo esc_html($area[1]); ?></p>
                                <p class="wpi-availability"><?php echo esc_html($index === 0 ? __('Core checks available', 'wp-internals') : ($index === 1 ? __('Database checks available', 'wp-internals') : __('Not available in this build', 'wp-internals'))); ?></p>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>
                <section class="panel stack" aria-labelledby="wpi-method-heading">
                    <h2 id="wpi-method-heading"><?php esc_html_e('How WP Internals will work', 'wp-internals'); ?></h2>
                    <ol>
                        <li><?php esc_html_e('Collect bounded, relevant evidence when diagnostics are requested.', 'wp-internals'); ?></li>
                        <li><?php esc_html_e('Explain findings, limitations and recommendations in plain language.', 'wp-internals'); ?></li>
                        <li><?php esc_html_e('Preview and explicitly authorize supported changes, then verify their results.', 'wp-internals'); ?></li>
                    </ol>
                    <p><?php esc_html_e('WP Internals is not a caching plugin. Its local functions will not require a cloud connection.', 'wp-internals'); ?></p>
                </section>
            </div>
        </div>
        <?php
    }
}
