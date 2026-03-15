<?php
/**
 * Plugin Name: FS Game
 * Description: Simple game with user balance and WooCommerce payment integration.
 * Version: 1.0
 * Author: Maga
 * Text Domain: fs-game
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FS_Game_Plugin {

    public function __construct() {
        add_action( 'user_register', array( $this, 'registration_reward' ) );
        add_action( 'template_redirect', array( $this, 'check_login' ) );
        add_shortcode( 'fs-game', array( $this, 'fs_game_shortcode' ) );
        add_action( 'init', array( $this, 'register_game_block' ) );
        register_activation_hook( __FILE__, array( $this, 'create_product' ) );
        add_action( 'wp_loaded', array( $this, 'handle_payment' ) );
        add_action( 'woocommerce_before_calculate_totals', array( $this, 'set_custom_price' ) );
        add_action( 'woocommerce_order_status_processing', array( $this, 'add_order_to_balance' ) );
        add_filter( 'woocommerce_order_item_name', array( $this, 'change_order_item_name' ), 10, 3 );
        add_action( 'init', array( $this, 'update_last_activity' ) );
        add_action( 'admin_menu', array( $this, 'fs_game_reminder_menu' ) );
        add_action( 'admin_init', array( $this, 'reminder_settings_register' ) );

        add_action( 'wp', array( $this, 'setup_reminder_cron' ) );
        add_action( 'fs_game_reminder_cron_hook', array( $this, 'send_inactive_user_emails' ) );

        add_action( 'phpmailer_init', array( $this, 'configure_smtp' ) );
    }

    public function configure_smtp( $phpmailer ) {
        //smtp configuration  needed
    }

    public function send_inactive_user_emails() {
        $days_limit     = get_option( 'reminder_days', 1 );
        $seconds_limit  = $days_limit * 24 * 60 * 60;
        $threshold_time = current_time( 'timestamp' ) - $seconds_limit;
        $args           = array(
                'meta_query' => array(
                        'relation' => 'OR',
                        array(
                                'key'     => 'last_activity',
                                'value'   => $threshold_time,
                                'compare' => '<',
                                'type'    => 'NUMERIC',
                        ),
                        array(
                                'key'     => 'last_activity',
                                'compare' => 'NOT EXISTS',
                        ),
                ),
        );

        $inactive_users = get_users( $args );

        if ( ! empty( $inactive_users ) ) {
            foreach ( $inactive_users as $user ) {
                $user_email   = $user->user_email;
                $user_name    = $user->display_name;
                $user_balance = get_user_meta( $user->ID, 'balance', true ) ?: 0;
                $mail_subject = get_option( 'reminder_subject', 'Oyuna geri dön!' );
                $email_body   = get_option( 'reminder_body', 'Salam {user_name}, balansın: {user_balance}' );
                $final_body   = str_replace(
                        array( '{user_name}', '{user_full_name}', '{user_email}', '{user_balance}' ),
                        array( $user_name, $user->display_name, $user_email, $user_balance ),
                        $email_body
                );
                wp_mail( $user_email, $mail_subject, $final_body );
            }
        }
    }

    public function setup_reminder_cron() {
        if ( ! wp_next_scheduled( 'fs_game_reminder_cron_hook' ) ) {
            $saved_time = get_option( 'reminder_time', '14:00' );
            $timestamp  = strtotime( $saved_time );
            wp_schedule_event( $timestamp, 'daily', 'fs_game_reminder_cron_hook' );
        }
    }

    public function fs_game_reminder_menu() {
        add_menu_page(
                'FS Game Reminder',
                'FS Game Reminder',
                'manage_options',
                'fs-game-reminder',
                array( $this, 'game_reminder_settings_page' ),
                'dashicons-email-alt',
                80
        );
    }

    public function reminder_settings_register() {
        register_setting( 'game_reminder_group', 'reminder_time' );
        register_setting( 'game_reminder_group', 'reminder_days' );
        register_setting( 'game_reminder_group', 'reminder_subject' );
        register_setting( 'game_reminder_group', 'reminder_body' );
        register_setting( 'game_reminder_group', 'smtp_host' );
        register_setting( 'game_reminder_group', 'smtp_port' );
        register_setting( 'game_reminder_group', 'smtp_user' );
        register_setting( 'game_reminder_group', 'smtp_pass' );
    }

    public function game_reminder_settings_page() {
        ?>
        <div class="wrap">
            <h1>Game Reminder Ayarları</h1>
            <form method="post" action="options.php">
                <?php
                settings_fields( 'game_reminder_group' );
                do_settings_sections( 'fs-game-reminder' );
                ?>
                <table class="form-table">
                    <tr>
                        <th>Saat</th>
                        <td><input type="time" name="reminder_time"
                                   value="<?php echo esc_attr( get_option( 'reminder_time' ) ); ?>"></td>
                    </tr>
                    <tr>
                        <th>Gün Limiti</th>
                        <td><input type="number" name="reminder_days"
                                   value="<?php echo esc_attr( get_option( 'reminder_days', 1 ) ); ?>"></td>
                    </tr>
                    <tr>
                        <th>Subject</th>
                        <td><input type="text" name="reminder_subject"
                                   value="<?php echo esc_attr( get_option( 'reminder_subject' ) ); ?>"
                                   class="regular-text"></td>
                    </tr>
                    <tr>
                        <th>Body</th>
                        <td><textarea name="reminder_body" rows="5"
                                      class="large-text"><?php echo esc_textarea( get_option( 'reminder_body' ) ); ?></textarea>
                        </td>
                    </tr>
                    <tr>
                        <th colspan="2">SMTP Ayarları</th>
                    </tr>
                    <tr>
                        <th>Host</th>
                        <td><input type="text" name="smtp_host"
                                   value="<?php echo esc_attr( get_option( 'smtp_host' ) ); ?>"></td>
                    </tr>
                    <tr>
                        <th>Port</th>
                        <td><input type="text" name="smtp_port"
                                   value="<?php echo esc_attr( get_option( 'smtp_port' ) ); ?>"></td>
                    </tr>
                    <tr>
                        <th>User</th>
                        <td><input type="text" name="smtp_user"
                                   value="<?php echo esc_attr( get_option( 'smtp_user' ) ); ?>"></td>
                    </tr>
                    <tr>
                        <th>Pass</th>
                        <td><input type="password" name="smtp_pass"
                                   value="<?php echo esc_attr( get_option( 'smtp_pass' ) ); ?>"></td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }

    public function update_last_activity() {
        if ( is_user_logged_in() ) {
            $user_id = get_current_user_id();
            update_user_meta( $user_id, 'last_activity', current_time( 'timestamp' ) );
        }
    }

    public function change_order_item_name( $item_name, $item ) {
        $product_id = get_option( 'fs_game_product_id' );
        if ( $item->get_product_id() == $product_id ) {
            $order = $item->get_order();
            $user  = get_user_by( 'id', $order->get_user_id() );
            if ( $user ) {
                $item_name = 'Balansin artirilmasi-' . $user->user_login;
            }
        }
        return $item_name;
    }

    public function add_order_to_balance( $order_id ) {
        $product_id = get_option( 'fs_game_product_id' );
        $order      = wc_get_order( $order_id );
        foreach ( $order->get_items() as $item ) {
            if ( $item->get_product_id() == $product_id ) {
                $real_balance  = get_user_meta( $order->get_user_id(), 'balance', true );
                $real_balance += $order->get_total();
                update_user_meta( $order->get_user_id(), 'balance', $real_balance );
            }
        }
    }

    public function set_custom_price( $cart ) {
        foreach ( $cart->get_cart() as $item ) {
            if ( isset( $item['custom_price'] ) ) {
                $item['data']->set_price( $item['custom_price'] );
            }
        }
    }

    public function handle_payment() {
        if ( isset( $_POST['pay'] ) && isset( $_POST['amount'] ) ) {
            $amount     = intval( $_POST['amount'] );
            $product_id = get_option( 'fs_game_product_id' );
            if ( $product_id && $amount > 0 ) {
                WC()->cart->empty_cart();
                WC()->cart->add_to_cart( $product_id, 1, 0, array(), array( 'custom_price' => $amount ) );
                wp_redirect( wc_get_checkout_url() );
                exit;
            }
        }
    }

    public function create_product() {
        $product_id = get_option( 'fs_game_product_id' );
        if ( $product_id && get_post_status( $product_id ) ) {
            return;
        }
        $new_product_id = wp_insert_post(
                array(
                        'post_title'  => 'FS Game',
                        'post_type'   => 'product',
                        'post_status' => 'publish',
                )
        );
        if ( ! is_wp_error( $new_product_id ) ) {
            update_post_meta( $new_product_id, '_price', 0 );
            update_post_meta( $new_product_id, '_catalog_visibility', 'hidden' );
            update_post_meta( $new_product_id, '_virtual', 'yes' );
            update_option( 'fs_game_product_id', $new_product_id );
        }
    }

    public function register_game_block() {
        wp_register_script(
                'fs-game-block',
                plugins_url( 'block.js', __FILE__ ),
                array(
                        'wp-blocks',
                        'wp-element',
                        'wp-block-editor',
                        'wp-components',
                )
        );
        register_block_type(
                'fs-game/game-block',
                array(
                        'editor_script'   => 'fs-game-block',
                        'render_callback' => array( $this, 'fs_game_shortcode' ),
                )
        );
    }

    public function registration_reward( $user_id ) {
        update_user_meta( $user_id, 'balance', 10 );
    }

    public function check_login() {
        if ( is_page( 'game' ) && ! is_user_logged_in() ) {
            wp_redirect( wp_login_url( get_permalink() ) );
            exit;
        }
    }

    public function fs_game_shortcode() {
        ob_start();
        $real_balance = get_user_meta( get_current_user_id(), 'balance', true );
        $message      = '';

        if ( isset( $_POST['fs_bet'] ) ) {
            $bet = intval( $_POST['fs_bet'] );
            if ( $real_balance < $bet ) {
                $message = 'Not enough money';
            } else {
                if ( rand( 0, 100 ) < 40 ) {
                    $message       = 'You win';
                    $real_balance += $bet;
                } else {
                    $message       = 'You lose';
                    $real_balance -= $bet;
                }
                update_user_meta( get_current_user_id(), 'balance', $real_balance );
            }
        }
        ?>
        <div>
            <div>Balance: ₼<?php echo esc_html( $real_balance ); ?></div>
            <?php
            if ( ! empty( $message ) ) {
                echo '<p>' . esc_html( $message ) . '</p>';
            }
            ?>
            <form method="post">
                <button type="submit" name="fs_bet" value="1">1 AZN</button>
                <button type="submit" name="fs_bet" value="5">5 AZN</button>
                <button type="submit" name="fs_bet" value="10">10 AZN</button>
            </form>
            <form method="post">
                <input type="number" name="amount">
                <button type="submit" name="pay">Pay</button>
            </form>
        </div>
        <?php
        return ob_get_clean();
    }
}

new FS_Game_Plugin();