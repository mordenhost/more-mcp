<?php
namespace Mordenhost_MCP\API\Controllers;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

abstract class Base_Controller {
    protected $controller;
    protected $namespace = 'mordenhost-mcp/v1';

    public function __construct( \Mordenhost_MCP\API\REST_Controller $controller ) {
        $this->controller = $controller;
    }

    protected function register( $route, array $endpoints ) {
        foreach ( $endpoints as $method => $callback ) {

            register_rest_route(
                $this->namespace,
                $route,
                array(
                    'methods'             => $method,
                    'callback'            => array( $this->controller, $callback ),
                    'permission_callback' => array( $this->controller, 'check_permission' ),
                )
            );
        }
    }
}
