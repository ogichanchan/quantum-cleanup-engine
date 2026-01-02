<?php
/**
 * Plugin Name: Quantum Cleanup Engine
 * Plugin URI: https://github.com/ogichanchan/quantum-cleanup-engine
 * Description: A unique PHP-only WordPress utility. A quantum style cleanup plugin acting as a engine. Focused on simplicity and efficiency.
 * Version: 1.0.0
 * Author: ogichanchan
 * Author URI: https://github.com/ogichanchan
 * License: GPLv2 or later
 * Text Domain: quantum-cleanup-engine
 */

// Deny direct access to the file.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Quantum_Cleanup_Engine class.
 *
 * This class encapsulates the entire functionality of the Quantum Cleanup Engine plugin.
 * It provides a single-file, PHP-only solution for database cleanup tasks within WordPress,
 * adhering to WordPress coding standards and specific project requirements.
 */
class Quantum_Cleanup_Engine {

    /**
     * Plugin slug constant.
     *
     * @var string
     */
    const SLUG = 'quantum-cleanup-engine';

    /**
     * Constructor.
     *
     * Initializes the plugin by setting up necessary action hooks for the
     * administration interface and cleanup processes.
     */
    public function __construct() {
        add_action( 'admin_menu', array( $this, 'add_admin_menu_page' ) );
        add_action( 'admin_init', array( $this, 'handle_cleanup_actions' ) );
        add_action( 'admin_notices', array( $this, 'display_admin_notices' ) );
    }

    /**
     * Adds the plugin's administration page to the WordPress dashboard menu.
     *
     * The page will be accessible under the 'Settings' menu.
     */
    public function add_admin_menu_page() {
        add_options_page(
            esc_html__( 'Quantum Cleanup Engine', 'quantum-cleanup-engine' ),
            esc_html__( 'Quantum Cleanup', 'quantum-cleanup-engine' ),
            'manage_options',
            self::SLUG,
            array( $this, 'render_admin_page' )
        );
    }

    /**
     * Handles the cleanup actions initiated from the admin page.
     *
     * This method verifies user capabilities, checks for the correct page,
     * and then calls the `perform_cleanup_action` method if a valid
     * cleanup action is requested via POST.
     */
    public function handle_cleanup_actions() {
        // Ensure the current user has 'manage_options' capability.
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        // Ensure we are on the correct plugin administration page.
        if ( ! isset( $_GET['page'] ) || self::SLUG !== $_GET['page'] ) {
            return;
        }

        // Define a list of valid cleanup actions that can be performed.
        $cleanup_actions = array(
            'qce_cleanup_revisions',
            'qce_cleanup_spam_comments',
            'qce_cleanup_trashed_comments',
            'qce_optimize_database',
        );

        // Iterate through possible actions and perform the one that was submitted.
        foreach ( $cleanup_actions as $action_key ) {
            if ( isset( $_POST[ $action_key ] ) ) {
                $this->perform_cleanup_action( $action_key );
                // Exit after performing an action to prevent further processing and redirect.
                break;
            }
        }
    }

    /**
     * Performs a specific cleanup action based on the provided action key.
     *
     * This method includes nonce verification for security, executes the
     * corresponding database operations, and stores a success/error message
     * in a transient for display on the next page load.
     *
     * @param string $action The key identifying the cleanup action to perform.
     */
    private function perform_cleanup_action( $action ) {
        // Verify the nonce for security.
        if ( ! wp_verify_nonce( $_POST['_wpnonce'], $action ) ) {
            wp_die( esc_html__( 'Security check failed.', 'quantum-cleanup-engine' ) );
        }

        global $wpdb; // Access the WordPress database object.
        $message = '';
        $type    = 'error'; // Default message type.

        switch ( $action ) {
            case 'qce_cleanup_revisions':
                // Delete post revisions directly from the posts table.
                $count = $wpdb->query( "DELETE FROM {$wpdb->posts} WHERE post_type = 'revision'" );
                if ( false !== $count ) {
                    $message = sprintf(
                        /* translators: %s: number of revisions deleted */
                        esc_html__( '%s post revisions deleted.', 'quantum-cleanup-engine' ),
                        number_format_i18n( $count )
                    );
                    $type    = 'success';
                } else {
                    $message = esc_html__( 'Failed to delete post revisions.', 'quantum-cleanup-engine' );
                }
                break;

            case 'qce_cleanup_spam_comments':
                // Delete comments marked as spam directly from the comments table.
                $count = $wpdb->query( "DELETE FROM {$wpdb->comments} WHERE comment_approved = 'spam'" );
                if ( false !== $count ) {
                    $message = sprintf(
                        /* translators: %s: number of spam comments deleted */
                        esc_html__( '%s spam comments deleted.', 'quantum-cleanup-engine' ),
                        number_format_i18n( $count )
                    );
                    $type    = 'success';
                } else {
                    $message = esc_html__( 'Failed to delete spam comments.', 'quantum-cleanup-engine' );
                }
                break;

            case 'qce_cleanup_trashed_comments':
                // Delete comments that are in the trash directly from the comments table.
                $count = $wpdb->query( "DELETE FROM {$wpdb->comments} WHERE comment_approved = 'trash'" );
                if ( false !== $count ) {
                    $message = sprintf(
                        /* translators: %s: number of trashed comments deleted */
                        esc_html__( '%s trashed comments deleted.', 'quantum-cleanup-engine' ),
                        number_format_i18n( $count )
                    );
                    $type    = 'success';
                } else {
                    $message = esc_html__( 'Failed to delete trashed comments.', 'quantum-cleanup-engine' );
                }
                break;

            case 'qce_optimize_database':
                // Optimize all WordPress-prefixed database tables.
                $tables = $wpdb->get_col( "SHOW TABLES LIKE '{$wpdb->prefix}%'" );
                $optimized_count = 0;
                foreach ( $tables as $table ) {
                    // $wpdb->query() returns false on error, 0 for no affected rows, or number of affected rows.
                    // For OPTIMIZE TABLE, it usually returns 0 or 1 per table depending on whether it actually needed optimizing.
                    if ( $wpdb->query( "OPTIMIZE TABLE `$table`" ) !== false ) {
                        $optimized_count++;
                    }
                }
                if ( $optimized_count > 0 ) {
                    $message = sprintf(
                        /* translators: %s: number of tables optimized */
                        esc_html__( '%s database tables optimized.', 'quantum-cleanup-engine' ),
                        number_format_i18n( $optimized_count )
                    );
                    $type    = 'success';
                } else {
                    $message = esc_html__( 'Failed to optimize database tables or no tables needed optimization.', 'quantum-cleanup-engine' );
                }
                break;

            default:
                $message = esc_html__( 'Unknown cleanup action.', 'quantum-cleanup-engine' );
                break;
        }

        // Store the cleanup result message in a transient for display on the next page load.
        set_transient( 'qce_admin_notice', array( 'message' => $message, 'type' => $type ), 30 ); // Message expires in 30 seconds.
        // Redirect back to the plugin's admin page to show the notice and prevent form resubmission.
        wp_safe_redirect( add_query_arg( 'page', self::SLUG, admin_url( 'options-general.php' ) ) );
        exit;
    }

    /**
     * Displays admin notices stored in a transient.
     *
     * This method retrieves a cleanup result message from a transient and
     * displays it as a standard WordPress admin notice.
     */
    public function display_admin_notices() {
        // Ensure the current user has 'manage_options' capability.
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        // Ensure we are on the correct plugin administration page.
        if ( ! isset( $_GET['page'] ) || self::SLUG !== $_GET['page'] ) {
            return;
        }

        $notice = get_transient( 'qce_admin_notice' );

        if ( $notice ) {
            $message = ! empty( $notice['message'] ) ? $notice['message'] : '';
            $type    = ! empty( $notice['type'] ) ? $notice['type'] : 'info'; // Default type if not specified.

            printf(
                '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
                esc_attr( $type ), // Escape HTML attribute for class.
                wp_kses_post( $message ) // Sanitize message content for safe HTML.
            );
            delete_transient( 'qce_admin_notice' ); // Delete the transient after display.
        }
    }

    /**
     * Renders the plugin's administration page content.
     *
     * This method outputs the HTML for the cleanup options, including current
     * counts of items to be cleaned and forms for triggering cleanup actions.
     * All CSS is embedded inline as per requirements.
     */
    public function render_admin_page() {
        // Verify user capabilities before rendering the page.
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'quantum-cleanup-engine' ) );
        }

        global $wpdb;

        // Retrieve current counts for display on the admin page.
        $revisions_count        = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision'" );
        $spam_comments_count    = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = 'spam'" );
        $trashed_comments_count = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = 'trash'" );

        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Quantum Cleanup Engine', 'quantum-cleanup-engine' ); ?></h1>
            <p class="description"><?php esc_html_e( 'A powerful yet simple tool to clean up your WordPress database, focusing on efficiency.', 'quantum-cleanup-engine' ); ?></p>

            <style type="text/css">
                /*
                 * Inline CSS for the plugin admin page.
                 * All styling is kept within this single PHP file as per requirements.
                 */
                .qce-card {
                    background: #fff;
                    border-left: 4px solid #0073aa; /* Default blue for actionable items */
                    box-shadow: 0 1px 1px rgba(0,0,0,.04);
                    margin-top: 20px;
                    padding: 15px 20px;
                }
                .qce-card h2 {
                    margin-top: 0;
                    margin-bottom: 10px;
                    font-size: 1.3em;
                }
                .qce-card p {
                    margin-bottom: 10px;
                    line-height: 1.5;
                }
                .qce-card .button-primary {
                    margin-top: 10px;
                }
                .qce-card .qce-count {
                    font-weight: bold;
                    color: #dc3232; /* Red for items needing cleanup */
                }
                .qce-card.optimized {
                    border-left-color: #46b450; /* Green for optimization (less urgent/different status) */
                }
                .qce-card.optimized .qce-count {
                    color: #46b450; /* Green for optimized status */
                }
            </style>

            <div id="poststuff">
                <div id="post-body" class="metabox-holder columns-2">
                    <div id="post-body-content" style="display: none;"></div><!-- Empty div to help with WordPress layout structure -->
                    <div id="postbox-container-1" class="postbox-container">
                        <div class="postbox">
                            <h2 class="hndle"><span><?php esc_html_e( 'About Quantum Cleanup Engine', 'quantum-cleanup-engine' ); ?></span></h2>
                            <div class="inside">
                                <p><?php esc_html_e( 'This plugin provides quick and efficient tools to reduce your database size and improve performance by removing unnecessary data.', 'quantum-cleanup-engine' ); ?></p>
                                <p><?php esc_html_e( 'It focuses on speed and simplicity, performing direct SQL operations when appropriate, while ensuring basic security checks.', 'quantum-cleanup-engine' ); ?></p>
                                <p><strong><?php esc_html_e( 'Disclaimer:', 'quantum-cleanup-engine' ); ?></strong> <?php esc_html_e( 'Always back up your database before performing any cleanup operations. Use at your own risk.', 'quantum-cleanup-engine' ); ?></p>
                            </div>
                        </div>
                    </div><!-- /postbox-container-1 -->
                    <div id="postbox-container-2" class="postbox-container">

                        <div class="qce-card">
                            <h2><?php esc_html_e( 'Clean Post Revisions', 'quantum-cleanup-engine' ); ?></h2>
                            <p><?php esc_html_e( 'Deletes all post revisions. Revisions store previous versions of your posts and pages, which can accumulate over time.', 'quantum-cleanup-engine' ); ?></p>
                            <p>
                                <?php
                                printf(
                                    /* translators: %s: number of post revisions */
                                    esc_html__( 'Currently %s post revisions found.', 'quantum-cleanup-engine' ),
                                    '<span class="qce-count">' . number_format_i18n( $revisions_count ) . '</span>'
                                );
                                ?>
                            </p>
                            <form method="post" action="<?php echo esc_url( admin_url( 'options-general.php?page=' . self::SLUG ) ); ?>">
                                <?php wp_nonce_field( 'qce_cleanup_revisions' ); ?>
                                <button type="submit" name="qce_cleanup_revisions" class="button button-primary">
                                    <?php esc_html_e( 'Clean Revisions Now', 'quantum-cleanup-engine' ); ?>
                                </button>
                            </form>
                        </div>

                        <div class="qce-card">
                            <h2><?php esc_html_e( 'Clean Spam Comments', 'quantum-cleanup-engine' ); ?></h2>
                            <p><?php esc_html_e( 'Permanently deletes all comments marked as spam.', 'quantum-cleanup-engine' ); ?></p>
                            <p>
                                <?php
                                printf(
                                    /* translators: %s: number of spam comments */
                                    esc_html__( 'Currently %s spam comments found.', 'quantum-cleanup-engine' ),
                                    '<span class="qce-count">' . number_format_i18n( $spam_comments_count ) . '</span>'
                                );
                                ?>
                            </p>
                            <form method="post" action="<?php echo esc_url( admin_url( 'options-general.php?page=' . self::SLUG ) ); ?>">
                                <?php wp_nonce_field( 'qce_cleanup_spam_comments' ); ?>
                                <button type="submit" name="qce_cleanup_spam_comments" class="button button-primary">
                                    <?php esc_html_e( 'Clean Spam Comments Now', 'quantum-cleanup-engine' ); ?>
                                </button>
                            </form>
                        </div>

                        <div class="qce-card">
                            <h2><?php esc_html_e( 'Clean Trashed Comments', 'quantum-cleanup-engine' ); ?></h2>
                            <p><?php esc_html_e( 'Permanently deletes all comments that are in the trash.', 'quantum-cleanup-engine' ); ?></p>
                            <p>
                                <?php
                                printf(
                                    /* translators: %s: number of trashed comments */
                                    esc_html__( 'Currently %s trashed comments found.', 'quantum-cleanup-engine' ),
                                    '<span class="qce-count">' . number_format_i18n( $trashed_comments_count ) . '</span>'
                                );
                                ?>
                            </p>
                            <form method="post" action="<?php echo esc_url( admin_url( 'options-general.php?page=' . self::SLUG ) ); ?>">
                                <?php wp_nonce_field( 'qce_cleanup_trashed_comments' ); ?>
                                <button type="submit" name="qce_cleanup_trashed_comments" class="button button-primary">
                                    <?php esc_html_e( 'Clean Trashed Comments Now', 'quantum-cleanup-engine' ); ?>
                                </button>
                            </form>
                        </div>

                        <div class="qce-card optimized">
                            <h2><?php esc_html_e( 'Optimize Database', 'quantum-cleanup-engine' ); ?></h2>
                            <p><?php esc_html_e( 'Optimizes your database tables. This can reclaim space and improve performance after a lot of data changes.', 'quantum-cleanup-engine' ); ?></p>
                            <form method="post" action="<?php echo esc_url( admin_url( 'options-general.php?page=' . self::SLUG ) ); ?>">
                                <?php wp_nonce_field( 'qce_optimize_database' ); ?>
                                <button type="submit" name="qce_optimize_database" class="button button-secondary">
                                    <?php esc_html_e( 'Optimize Database Now', 'quantum-cleanup-engine' ); ?>
                                </button>
                            </form>
                        </div>

                    </div><!-- /postbox-container-2 -->
                </div><!-- /post-body -->
                <br class="clear">
            </div><!-- /poststuff -->
        </div><!-- /wrap -->
        <?php
    }
}

// Instantiate the plugin class to initialize its functionality.
new Quantum_Cleanup_Engine();
?>