<?php

namespace UIBMS\WPInternals\Admin;

if (!defined('ABSPATH')) {
    exit;
}

final class Dashboard
{
    public static function render()
    {
        // Defense in depth: no rendering through a direct callback invocation.
        if (!current_user_can(Menu::CAPABILITY)) {
            wp_die(esc_html__('You are not allowed to view WP Internals.', 'wp-internals'), '', array('response' => 403));
            return;
        }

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
            <div id="wpi-dashboard" class="stack" data-uibms data-theme="light" data-palette="default" data-density="compact" data-shape="soft" data-border="subtle" data-shadow="none" data-effects="minimal">
                <section class="panel stack" aria-labelledby="wpi-overview-heading">
                    <header class="cluster">
                        <h2 id="wpi-overview-heading"><?php esc_html_e('Overview', 'wp-internals'); ?></h2>
                        <span class="wpi-status"><?php esc_html_e('Not verified', 'wp-internals'); ?></span>
                    </header>
                    <p class="lead"><?php esc_html_e('Understand your WordPress site before making changes.', 'wp-internals'); ?></p>
                    <p><?php esc_html_e('No diagnostics have been run. This development build provides the administration foundation; diagnostic checks are not yet available.', 'wp-internals'); ?></p>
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
                                <dt><?php esc_html_e('Last diagnostic run', 'wp-internals'); ?></dt>
                                <dd><?php esc_html_e('Not yet run', 'wp-internals'); ?></dd>
                            </div>
                        </dl>
                    </details>
                </section>
                <section class="stack" aria-labelledby="wpi-areas-heading">
                    <h2 id="wpi-areas-heading"><?php esc_html_e('Diagnostic and optimization areas', 'wp-internals'); ?></h2>
                    <p><?php esc_html_e('The following areas describe planned capabilities. They are not actionable in this build.', 'wp-internals'); ?></p>
                    <div class="grid">
                        <?php foreach ($areas as $area) : ?>
                            <article class="panel stack">
                                <h3><?php echo esc_html($area[0]); ?></h3>
                                <p><?php echo esc_html($area[1]); ?></p>
                                <p class="wpi-availability"><?php esc_html_e('Not available in this build', 'wp-internals'); ?></p>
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
