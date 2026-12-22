<?php
namespace Mordenhost_MCP\API\Controllers;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Media_Controller extends Base_Controller {
    public function register_routes() {
        $this->register( '/media', [
            'GET' => 'get_media',
            'POST' => 'upload_media',
        ] );
        $this->register( '/media/(?P<id>\d+)', [
            'GET' => 'get_media_item',
            'DELETE' => 'delete_media',
        ] );
    }
}
