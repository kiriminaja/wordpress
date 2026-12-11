<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
if ( ! current_user_can( 'manage_woocommerce' ) ) {
    wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'kiriminaja-official' ) );
}

class Kiriof_SettingIndex {
    function __construct(){
		$settingsPageData = new \KiriminAjaOfficial\Services\SettingsPageData();
		extract( $settingsPageData->prepare( false ), EXTR_SKIP );
    
		// Share section dispatch and the account authentication view in both states.
		include KIRIOF_DIR . 'templates/setting/setuped/index.php';
    }
}


new Kiriof_SettingIndex();







?>