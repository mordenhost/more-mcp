<?php
namespace Mordenhost_MCP\API\Controllers;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Posts_Controller extends Base_Controller {
    public function register_routes() {
        $this->register( '/posts', [
            'GET' => 'get_posts',
            'POST' => 'create_post',
        ] );
        $this->register( '/posts/(?P<id>\d+)', [
            'GET' => 'get_post',
            'PUT' => 'update_post',
            'DELETE' => 'delete_post',
        ] );
    }
}
