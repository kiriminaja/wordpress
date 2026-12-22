<?php
namespace KiriminAjaOfficial\Migration;

use KiriminAjaOfficial\Services\TransactionDeliveryType;

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SetupMigration {
    /** Autoloaded plugin version whose schema was fully verified on this site. */
    public const string SCHEMA_VERSION_OPTION = 'kiriof_schema_version';
    
    public $suffix = '';
    
    /**
     * Run the migrations once per plugin version instead of on every request.
     *
     * The version is recorded only after the schema is verified, so a failed
     * change is retried on the next request.
     *
     * @return bool Whether the migrations ran.
     */
    public function maybeRun(): bool {
        if ( KIRIOF_VERSION === get_option( self::SCHEMA_VERSION_OPTION, '' ) ) {
            return false;
        }

        $this->register();
        if ( $this->isSchemaCurrent() ) {
            update_option( self::SCHEMA_VERSION_OPTION, KIRIOF_VERSION, true );
        }

        return true;
    }

    public function register(){
        self::settingsTable();
        self::transactionsTable();
        self::instantMetadataTable();
        self::paymentsTable();
        self::regionCacheTables();
        self::shipmentLocationTable();
    }
    
    /** Verify the result of every migration step. */
    private function isSchemaCurrent(): bool {
        global $wpdb;

        // These steps verify their own columns before recording completion.
        foreach ( array( 'kiriof_transaction_partition_v1', 'kiriof_instant_metadata_v1' ) as $step ) {
            if ( '1' !== get_option( $step, '' ) ) {
                return false;
            }
        }

        $required_columns = array(
            'kiriminaja_settings'          => array( 'id', 'key', 'value' ),
            'kiriminaja_payments'          => array( 'id', 'pickup_number', 'status', 'method', 'order_amt', 'pickup_schedule', 'created_at' ),
            'kiriminaja_provinces'         => array( 'id', 'name', 'updated_at' ),
            'kiriminaja_cities'            => array( 'id', 'province_id', 'name', 'updated_at' ),
            'kiriminaja_shipment_location' => array( 'id', 'name', 'phone', 'address', 'sub_district_id', 'sub_district_name', 'address_2', 'city', 'state', 'country', 'zip_code', 'latitude', 'longitude', 'is_default', 'is_active', 'created_at', 'updated_at' ),
        );
        foreach ( $required_columns as $table => $columns ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema verification runs once per plugin version.
            $actual = $wpdb->get_col( $wpdb->prepare( 'DESCRIBE %i', $wpdb->prefix . $table ), 0 );
            if ( ! is_array( $actual ) || array_diff( $columns, $actual ) ) {
                return false;
            }
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema verification runs once per plugin version.
        $value  = $wpdb->get_row( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $wpdb->prefix . 'kiriminaja_settings', 'value' ) );
        $engine = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS WHERE Name = %s', $wpdb->prefix . 'kiriminaja_settings' ) );
        $status = $wpdb->get_row( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $wpdb->prefix . 'kiriminaja_payments', 'status' ) );
        // Reconnecting only updates this row, so a failed insert must be retried here.
        $is_top = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE `key` = %s', $wpdb->prefix . 'kiriminaja_settings', 'is_top' ) );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        return (int) $is_top > 0
            && is_object( $value ) && 'longtext' === strtolower( (string) $value->Type )
            && is_object( $engine ) && 'innodb' === strtolower( (string) $engine->Engine )
            && is_object( $status ) && str_contains( (string) $status->Type, "'cancelled'" );
    }

    private function settingsTable(){
        global $wpdb;
        /** Settings Table*/
        $suffix     = preg_replace( '/[^a-zA-Z0-9_]/', '', (string) $this->suffix );
        $table_name = esc_sql( $wpdb->prefix . 'kiriminaja_settings' . $suffix );
        
        /** Only create table if not exist */
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) ) !== $table_name ) {
            //phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
            $sql = "CREATE TABLE `" . $table_name . "` (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            `key` varchar(255) NULL,
            `value` longtext NULL,
            UNIQUE KEY id (id)
            ) ENGINE=InnoDB;";
            require_once(ABSPATH . '/wp-admin/includes/upgrade.php');
            dbDelta($sql);
            /** Settings Table Value*/
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching	
            $wpdb->query(
                $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    "INSERT INTO `$table_name` (`key`, `value`) VALUES
                    (%s, %s),
                    (%s, %s),
                    (%s, %s),
                    (%s, %s),
                    (%s, %s),
                    (%s, %s),
                    (%s, %s),
                    (%s, %s),
                    (%s, %s),
                    (%s, %s),
                    (%s, %s),
                    (%s, %s),
                    (%s, %s),
                    (%s, %s)",
                    'api_key', null,
                    'setup_key', null,
                    'oid_prefix', null,
                    'origin_name', null,
                    'origin_phone', null,
                    'origin_address', null,
                    'origin_sub_district_id', null,
                    'origin_sub_district_name', null,
                    'origin_latitude', null,
                    'origin_longitude', null,
                    'callback_url', null,
                    'origin_zip_code', null,
                    'enable_cod', 'yes',
                    'enable_insurance', 'yes'
                )
            );
        }
        
        // Service selections and the all-courier name mirror exceed the old 255-character limit.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $value_column = $wpdb->get_row( $wpdb->prepare( "SHOW COLUMNS FROM `$table_name` LIKE %s", 'value' ) );
        if ( $value_column && 'longtext' !== strtolower( (string) $value_column->Type ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $wpdb->query( "ALTER TABLE `$table_name` MODIFY COLUMN `value` longtext NULL" );
        }

        // Policy saves update three related rows in a transaction, including on older installs.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $table_status = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS WHERE Name = %s', $table_name ) );
        if ( $table_status && 'innodb' !== strtolower( (string) $table_status->Engine ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $wpdb->query( "ALTER TABLE `$table_name` ENGINE=InnoDB" );
        }

        /** Alters*/
        // Ensure is_top row exists for existing installs (added after initial release).
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rowExists = $wpdb->get_var( $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "SELECT COUNT(*) FROM `$table_name` WHERE `key` = %s",
            'is_top'
        ) );
        if ( ! $rowExists ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->insert( $table_name, array( 'key' => 'is_top', 'value' => 'no' ), array( '%s', '%s' ) );
        }
    }
    
    /**
     * Updates 
     * [+] add Coloumn canceled_at
     * [+] add value cancaled in status
     */
    private function transactionsTable(){
        global $wpdb;
        // Independent of onboarding/setup sync state: upgraded v3 stores need this schema too.
        $version_key = 'kiriof_transaction_partition_v1' . preg_replace( '/[^a-zA-Z0-9_]/', '', (string) $this->suffix );
        if ( '1' === get_option( $version_key, '' ) ) {
            return;
        }
        /** Transactions Table*/
        $suffix     = preg_replace( '/[^a-zA-Z0-9_]/', '', (string) $this->suffix );
        $table_name = esc_sql( $wpdb->prefix . 'kiriminaja_transactions' . $suffix );
        $status_updated = true;
        /** Only create table if not exist */
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) ) !== $table_name ) {
            
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
            $sql = "CREATE TABLE `" . $table_name . "`(
                id mediumint(9) NOT NULL AUTO_INCREMENT,
                `order_id` varchar(100) DEFAULT NULL,
                `shipping_info` text DEFAULT NULL,
                `destination_sub_district_id` int(11) DEFAULT NULL,
                `destination_sub_district` varchar(255) DEFAULT NULL,
                `pickup_number` varchar(100) DEFAULT NULL,
                `status` enum('new','request_pickup','pending','finished','shipped','return','returned','rejected','canceled') NOT NULL DEFAULT 'new',
                `service` varchar(50) DEFAULT NULL,
                `service_name` varchar(50) DEFAULT NULL,
                `delivery_type` varchar(20) NOT NULL DEFAULT 'express',
                KEY `delivery_type` (`delivery_type`),
                `vehicle` varchar(20) DEFAULT NULL,
                `instant_status_code` int DEFAULT NULL,
                `instant_payment_status` varchar(20) DEFAULT NULL,
                `instant_payment_method` varchar(20) DEFAULT NULL,
                `instant_payment_id` varchar(100) DEFAULT NULL,
                `destination_latitude` double DEFAULT NULL,
                `destination_longitude` double DEFAULT NULL,
                `live_tracking_url` text DEFAULT NULL,
                `awb` varchar(100) DEFAULT NULL,
                `rejected_reason` varchar(255) DEFAULT NULL,
                `weight` int(11) DEFAULT NULL,
                `width` double NOT NULL DEFAULT 0,
                `height` double NOT NULL DEFAULT 0,
                `length` double NOT NULL DEFAULT 0,
                `shipping_cost` double DEFAULT NULL,
                `insurance_cost` double DEFAULT NULL,
                `cod_fee` double DEFAULT NULL,
                `transaction_value` double DEFAULT NULL,
                `discount_amount` double DEFAULT NULL,
                `discount_percentage` double DEFAULT NULL,
                `woocommerce_discount_amount` decimal(15,2) NOT NULL DEFAULT 0,
                `woocommerce_discount_description` varchar(255) DEFAULT NULL,
                `is_deficit` tinyint(1) NOT NULL DEFAULT 0,
                `is_printed` tinyint(1) NOT NULL DEFAULT 0,
                `printed_at` timestamp NULL DEFAULT NULL,
                `cod_minimum` decimal(15,2) DEFAULT NULL,
                `created_at` timestamp NULL DEFAULT NULL,
                `request_pickup_at` timestamp NULL DEFAULT NULL,
                `shipped_at` timestamp NULL DEFAULT NULL,
                `return_finished_at` timestamp NULL DEFAULT NULL,
                `finished_at` timestamp NULL DEFAULT NULL,
                `rejected_at` timestamp NULL DEFAULT NULL,
                `returned_at` timestamp NULL DEFAULT NULL,
                `canceled_at` timestamp NULL DEFAULT NULL,
                `wp_wc_order_stat_order_id` int(11) DEFAULT NULL,
                `shipment_location_id` int(11) DEFAULT NULL,
                `shipment_location_snapshot` text DEFAULT NULL,
                UNIQUE KEY id (id)
            );";
            require_once(ABSPATH . '/wp-admin/includes/upgrade.php');
            dbDelta($sql);
            
        }else{
             /** Alters*/
             // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching	
            $columns = $wpdb->get_col("DESCRIBE `$table_name`", 0);
            if ( ! is_array( $columns ) || empty( $columns ) || '' !== $wpdb->last_error ) {
                return;
            }
            // Add 'canceled_at' column if it doesn't exist
            if (!in_array('canceled_at', $columns)) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Migration: one-time schema modification, no caching needed
                $wpdb->query("ALTER TABLE `$table_name` ADD canceled_at timestamp NULL DEFAULT NULL");
            }
            // Ensure 'status' column has the correct enum values
            if ( in_array( 'status', $columns, true ) ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $status_column  = $wpdb->get_row( $wpdb->prepare( "SHOW COLUMNS FROM `$table_name` LIKE %s", 'status' ) );
                $status_type    = "enum('new','request_pickup','pending','finished','shipped','return','returned','rejected','canceled')";
                $status_updated = null !== $status_column;

                if ( $status_column && (
                    $status_type !== $status_column->Type ||
                    'NO' !== $status_column->Null ||
                    'new' !== $status_column->Default
                ) ) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Migration: one-time schema modification, no caching needed
                    $status_updated = false !== $wpdb->query( "ALTER TABLE `$table_name` MODIFY COLUMN status enum('new','request_pickup','pending','finished','shipped','return','returned','rejected','canceled') NOT NULL DEFAULT 'new'" );
                }
            }
            // Add 'discount_amount' column if it doesn't exist
            if (!in_array('discount_amount', $columns)) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Migration: one-time schema modification, no caching needed
                $wpdb->query("ALTER TABLE `$table_name` ADD discount_amount double DEFAULT NULL");
            }
            // Add 'discount_percentage' column if it doesn't exist
            if (!in_array('discount_percentage', $columns)) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Migration: one-time schema modification, no caching needed
                $wpdb->query("ALTER TABLE `$table_name` ADD discount_percentage double DEFAULT NULL");
            }
            if (!in_array('woocommerce_discount_amount', $columns)) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Migration: one-time schema modification, no caching needed
                $wpdb->query("ALTER TABLE `$table_name` ADD woocommerce_discount_amount decimal(15,2) NOT NULL DEFAULT 0");
            }
            if (!in_array('woocommerce_discount_description', $columns)) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Migration: one-time schema modification, no caching needed
                $wpdb->query("ALTER TABLE `$table_name` ADD woocommerce_discount_description varchar(255) DEFAULT NULL");
            }
            if (!in_array('is_deficit', $columns)) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Migration: one-time schema modification, no caching needed
                $wpdb->query("ALTER TABLE `$table_name` ADD is_deficit tinyint(1) NOT NULL DEFAULT 0");
            }
            if (!in_array('cod_minimum', $columns)) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Migration: one-time schema modification, no caching needed
                $wpdb->query("ALTER TABLE `$table_name` ADD cod_minimum decimal(15,2) DEFAULT NULL");
            }
            if (!in_array('is_printed', $columns)) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Migration: one-time schema modification, no caching needed
                $wpdb->query("ALTER TABLE `$table_name` ADD is_printed tinyint(1) NOT NULL DEFAULT 0");
            }
            if (!in_array('printed_at', $columns)) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Migration: one-time schema modification, no caching needed
                $wpdb->query("ALTER TABLE `$table_name` ADD printed_at timestamp NULL DEFAULT NULL");
            }
            if (!in_array('shipment_location_id', $columns)) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Migration: one-time schema modification, no caching needed
                $wpdb->query("ALTER TABLE `$table_name` ADD shipment_location_id int(11) DEFAULT NULL");
            }
            if (!in_array('shipment_location_snapshot', $columns)) {
               // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Migration: one-time schema modification, no caching needed
                $wpdb->query("ALTER TABLE `$table_name` ADD shipment_location_snapshot text DEFAULT NULL");
            }
            if (!in_array('delivery_type', $columns)) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $wpdb->query("ALTER TABLE `$table_name` ADD delivery_type varchar(20) NOT NULL DEFAULT 'express'");
            }
            if (!in_array('vehicle', $columns)) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $wpdb->query("ALTER TABLE `$table_name` ADD vehicle varchar(20) DEFAULT NULL");
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $delivery_type_index = $wpdb->get_row( $wpdb->prepare( "SHOW INDEX FROM `$table_name` WHERE Key_name = %s", 'delivery_type' ) );
            if ( ! $delivery_type_index ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $wpdb->query("ALTER TABLE `$table_name` ADD KEY delivery_type (delivery_type)");
            }
            // Legacy rows predate the partition column; classify documented Instant couriers.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $backfilled = $wpdb->query(
                $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifier is derived from the WordPress prefix and sanitized migration suffix; data values are prepared.
                    "UPDATE `$table_name` SET delivery_type = %s WHERE delivery_type != %s AND LOWER(TRIM(service)) IN ('gosend','grab_express','borzo')",
                    TransactionDeliveryType::normalize( 'instant' ),
                    TransactionDeliveryType::normalize( 'instant' )
                )
            );
            
        }
        // Verify the schema before marking complete; failed DDL must be retried.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $columns = $wpdb->get_col( "DESCRIBE `$table_name`", 0 );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $index = $wpdb->get_row( $wpdb->prepare( "SHOW INDEX FROM `$table_name` WHERE Key_name = %s", 'delivery_type' ) );
        // Later successful queries clear last_error, so verify every added column and
        // retain the status inspection/ALTER result rather than relying on the final query's error.
        $required_columns = array(
            'status', 'canceled_at', 'discount_amount', 'discount_percentage',
            'woocommerce_discount_amount', 'woocommerce_discount_description',
            'is_deficit', 'cod_minimum', 'is_printed', 'printed_at',
            'shipment_location_id', 'shipment_location_snapshot', 'delivery_type', 'vehicle',
        );
        if ( $status_updated && ( ! isset( $backfilled ) || false !== $backfilled ) && ! array_diff( $required_columns, $columns ) && $index && empty( $wpdb->last_error ) ) {
            update_option( $version_key, '1', false );
        }
    }
    
    /** Add nullable remote metadata independently of the existing partition migration. */
    private function instantMetadataTable() {
        global $wpdb;

        $suffix      = preg_replace( '/[^a-zA-Z0-9_]/', '', (string) $this->suffix );
        $version_key = 'kiriof_instant_metadata_v1' . $suffix;
        if ( '1' === get_option( $version_key, '' ) ) {
            return;
        }
        $table_name = esc_sql( $wpdb->prefix . 'kiriminaja_transactions' . $suffix );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) ) !== $table_name ) {
            return;
        }
        $definitions = array(
            'instant_status_code'    => 'int DEFAULT NULL',
            'instant_payment_status' => 'varchar(20) DEFAULT NULL',
            'instant_payment_method' => 'varchar(20) DEFAULT NULL',
            'instant_payment_id'     => 'varchar(100) DEFAULT NULL',
            'destination_latitude'   => 'double DEFAULT NULL',
            'destination_longitude'  => 'double DEFAULT NULL',
            'live_tracking_url'      => 'text DEFAULT NULL',
        );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $columns = $wpdb->get_col( "DESCRIBE `$table_name`", 0 );
        if ( ! is_array( $columns ) || ! empty( $wpdb->last_error ) ) {
            return;
        }
        $successful = true;
        foreach ( $definitions as $field => $definition ) {
            if ( ! in_array( $field, $columns, true ) ) {
                $column_name = esc_sql( $field );
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifiers and definitions are fixed internal values.
                $result = $wpdb->query( "ALTER TABLE `$table_name` ADD `$column_name` $definition" );
                $successful = $successful && false !== $result && empty( $wpdb->last_error );
            }
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $columns = $wpdb->get_col( "DESCRIBE `$table_name`", 0 );
        if ( $successful && is_array( $columns ) && ! array_diff( array_keys( $definitions ), $columns ) && empty( $wpdb->last_error ) ) {
            update_option( $version_key, '1', false );
        }
    }

    private function paymentsTable(){
        global $wpdb;
        /** Payments Table*/
        $suffix     = preg_replace( '/[^a-zA-Z0-9_]/', '', (string) $this->suffix );
        $table_name = esc_sql( $wpdb->prefix . 'kiriminaja_payments' . $suffix );
        
        /** Only create table if not exist */
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) ) !== $table_name ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
            $sql = "CREATE TABLE `" . $table_name . "`(
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            `pickup_number` varchar(100) DEFAULT NULL,
            `status` enum('paid','unpaid','cancelled') DEFAULT NULL,
            `method` varchar(50) DEFAULT NULL,
            `order_amt` int(11) DEFAULT 1,
            `pickup_schedule` timestamp NULL DEFAULT NULL,
            `created_at` timestamp NULL DEFAULT NULL,
            UNIQUE KEY id (id)
            );";
            require_once(ABSPATH . '/wp-admin/includes/upgrade.php');
            dbDelta($sql);
        }
        // Existing installs must admit cancellation before page-load reconciliation.
        // Inspect on each migration run so a failed schema change is retried.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identity is internal and sanitized above.
        $status_column = $wpdb->get_row( $wpdb->prepare( "SHOW COLUMNS FROM `$table_name` LIKE %s", 'status' ) );
        if ( $status_column && empty( $wpdb->last_error ) && false === strpos( (string) $status_column->Type, "'cancelled'" ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed enum definition; table identity is internal and sanitized above.
            $wpdb->query( "ALTER TABLE `$table_name` MODIFY COLUMN `status` enum('paid','unpaid','cancelled') DEFAULT NULL" );
        }
    }

    private function regionCacheTables(){
        global $wpdb;

        require_once(ABSPATH . '/wp-admin/includes/upgrade.php');

        $provinces_table  = esc_sql( $wpdb->prefix . 'kiriminaja_provinces' );
        $cities_table     = esc_sql( $wpdb->prefix . 'kiriminaja_cities' );
        $charset_collate  = $wpdb->get_charset_collate();

        $provinces_sql = "CREATE TABLE `" . $provinces_table . "` (
            `id` bigint(20) NOT NULL,
            `name` varchar(191) NOT NULL,
            `updated_at` timestamp NULL DEFAULT NULL,
            PRIMARY KEY  (`id`),
            KEY `name` (`name`)
        ) " . $charset_collate . ";";

        $cities_sql = "CREATE TABLE `" . $cities_table . "` (
            `id` bigint(20) NOT NULL,
            `province_id` bigint(20) NOT NULL,
            `name` varchar(191) NOT NULL,
            `updated_at` timestamp NULL DEFAULT NULL,
            PRIMARY KEY  (`id`),
            KEY `province_id` (`province_id`),
            KEY `name` (`name`)
        ) " . $charset_collate . ";";

        dbDelta($provinces_sql);
        dbDelta($cities_sql);
    }

    /**
     * Shipment Locations Table.
     *
     * Stores independent fulfillment origins for the multi-origin shipping
     * feature. One row is flagged as the active default fallback.
     */
    private function shipmentLocationTable(){
        global $wpdb;

        require_once(ABSPATH . '/wp-admin/includes/upgrade.php');

        $table_name      = esc_sql( $wpdb->prefix . 'kiriminaja_shipment_location' );
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE `" . $table_name . "` (
            `id` bigint(20) NOT NULL AUTO_INCREMENT,
            `name` varchar(191) NOT NULL DEFAULT '',
            `phone` varchar(50) NOT NULL DEFAULT '',
            `address` text NULL,
            `sub_district_id` bigint(20) NOT NULL DEFAULT 0,
                `sub_district_name` varchar(191) NOT NULL DEFAULT '',
                `address_2` varchar(255) NOT NULL DEFAULT '',
                `city` varchar(191) NOT NULL DEFAULT '',
                `state` varchar(191) NOT NULL DEFAULT '',
                `country` varchar(12) NOT NULL DEFAULT '',
                `zip_code` varchar(20) NOT NULL DEFAULT '',
            `latitude` varchar(50) NOT NULL DEFAULT '',
            `longitude` varchar(50) NOT NULL DEFAULT '',
            `is_default` tinyint(1) NOT NULL DEFAULT 0,
            `is_active` tinyint(1) NOT NULL DEFAULT 1,
            `created_at` timestamp NULL DEFAULT NULL,
            `updated_at` timestamp NULL DEFAULT NULL,
            PRIMARY KEY  (`id`),
            KEY `is_default` (`is_default`),
            KEY `is_active` (`is_active`)
        ) ENGINE=InnoDB " . $charset_collate . ";";

        dbDelta($sql);
    }
}
