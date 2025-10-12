<?php
include_once 'vendor/autoload.php';
include_once 'core/ProductTypeContainer.php';

use Carbon_Fields\Carbon_Fields;
use Carbon_Fields\Container\Woo_Product_Type_Container;


Carbon_Fields::extend( Woo_Product_Type_Container::class, function( $container ) {
	// Extract the arguments from the container
	$arguments = $container['arguments'];
	$id = $arguments['id'];
	$name = $arguments['name'];  
	$type = $arguments['type'];
	$condition_collection = Carbon_Fields::resolve( 'container_condition_fulfillable_collection' );
	$condition_translator = Carbon_Fields::resolve( 'container_condition_translator_json' );
	
	return new Woo_Product_Type_Container( $id, $name, $type, $condition_collection, $condition_translator );
} );
