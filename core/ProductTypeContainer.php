<?php

namespace Carbon_Fields\Container;
use Carbon_Fields\Container\Container;
use Carbon_Fields\Helper\Helper;
use Carbon_Fields\Datastore\Datastore;
use Carbon_Fields\Exception\Incorrect_Syntax_Exception;

/**
 * Field container designed to extend WordPress custom fields functionality,
 * providing easier user interface to add, edit and delete text, media files,
 * location information and more.
 */
class Woo_Product_Type_Container extends Container
{
	/**
	 * ID of the post the container is working with
	 *
	 * @see init()
	 * @var int
	 */
	protected $post_id;

	/**
	 * Post Types
	 * 
	 */
	protected $post_types;

	/**
	 * Determines whether revisions are disabled for this container
	 *
	 * @var bool
	 */
	protected $revisions_disabled = false;

	/**
	 * List of default container settings
	 *
	 * @see init()
	 * @var array
	 */
	public $settings = array(
		'meta_box_context' => 'normal',
		'meta_box_priority' => 'high',
	);

	/**
	 * {@inheritDoc}
	 */
	public function __construct($id, $title, $type, $condition_collection, $condition_translator)
	{
		parent::__construct($id, $title, $type, $condition_collection, $condition_translator);

		if (!$this->get_datastore()) {
			$this->set_datastore(Datastore::make('post_meta'), $this->has_default_datastore());
		}
	}

	/**
	 * Override the type for JavaScript rendering
	 * This ensures Carbon Fields JS recognizes this as a post_meta container
	 */
	public function get_type()
	{
		return 'post_meta';
	}

	public function get_post_type_visibility()
	{
		$all_post_types = get_post_types();
		$evaluated_collection = $this->condition_collection->evaluate(array('post_type'), true, array(), true);

		$shown_on = array();
		foreach ($all_post_types as $post_type) {
			$environment = array(
				'post_type' => $post_type,
			);
			if ($evaluated_collection->is_fulfilled($environment)) {
				$shown_on[] = $post_type;
			}
		}
		return $shown_on;
	}


	function wk_add_music_product_type($types)
	{
		$types[$this->get_id()] = __($this->title, $this->get_id());
		return $types;
	}

	function wk_music_product_tab($tabs)
	{
		$tabs[$this->get_id()] = array(
			'label' => __($this->title, $this->get_id()),
			'target' => $this->get_id() . '_product_data',
			'class' => 'show_if_' . $this->get_id(),
		);
		return $tabs;
	}

	function wk_music_product_tab_product_tab_content()
	{
		global $post;

		// Set the current post ID for the container
		if ($post && $post->ID) {
			$this->set_post_id($post->ID);
		}


		?>
		<div id='<?php echo esc_attr($this->get_id() . ''); ?>' class='panel woocommerce_options_panel'>
			<div class='options_group'>
				<?php
				// Use the template to render fields properly
				$this->render();
				?>
			</div>
		</div>
		<?php
	}


	/**
	 * Create DataStore instance, set post ID to operate with (if such exists).
	 * Bind attach() and save() to the appropriate WordPress actions.
	 */
	public function init()
	{
		$input = stripslashes_deep($_GET);
		$request_post_id = isset($input['post']) ? intval($input['post']) : 0;
		if ($request_post_id > 0) {
			$this->set_post_id($request_post_id);
		}

		add_action('admin_init', array($this, '_attach'));
		add_action('save_post', array($this, '_save'));

		// support for attachments
		add_action('add_attachment', array($this, '_save'));
		add_action('edit_attachment', array($this, '_save'));

		// Add WooCommerce hooks
		add_filter('product_type_selector', array($this, 'wk_add_music_product_type'));
		add_filter('woocommerce_product_data_tabs', array($this, 'wk_music_product_tab'));
		add_action('woocommerce_product_data_panels', array($this, 'wk_music_product_tab_product_tab_content'));

		// Ensure Carbon Fields assets are loaded on product pages
		add_action('admin_enqueue_scripts', array($this, 'enqueue_assets'));

		// Additional save hook for WooCommerce
		add_action('woocommerce_process_product_meta', array($this, '_save'));

		// Register the custom product type
		add_action('init', array($this, 'register_product_type'));

		add_filter('woocommerce_product_class', [$this, 'create_product_class'], 10, 2);
	}

	public function product_class($classname, $product_type)
	{
		if ($product_type === $this->get_id()) {
			return $this->get_id();
		}
		return $classname;
	}

	/**
	 * Enqueue Carbon Fields assets on product pages
	 */
	public function enqueue_assets($hook_suffix)
	{
		global $post_type, $pagenow;

		// Only load on product edit pages
		if ($post_type === 'product' && in_array($pagenow, ['post.php', 'post-new.php'])) {
			// Force Carbon Fields to enqueue its assets
			do_action('carbon_fields_enqueue_scripts');
		}
	}

	/**
	 * Register the custom WooCommerce product type based on container ID
	 */
	public function register_product_type()
	{
		$product_type = $this->get_id();

		// Include the custom product class file
		$class_file = plugin_dir_path(__FILE__) . '../../includes/class-wc-product-music.php';
		if (file_exists($class_file)) {
			include_once $class_file;
		}
	}

	/**
	 * Create a dynamic WooCommerce product class
	 * 
	 * @param string $classname The existing classname
	 * @param string $product_type The product type identifier
	 * @return string The classname to use
	 */
	public function create_product_class($classname, $product_type)
	{
		// If this is our custom product type, return our custom class
		if ($product_type === $this->get_id()) {
			$class_name = 'WC_Product_' . ucfirst($this->get_id());

			// Only create the class if it doesn't already exist
			if (!class_exists($class_name)) {
				// Use a closure-based approach to create the class dynamically
				$class_definition = "
					class {$class_name} extends WC_Product {
						public function __construct(\$product) {
							\$this->product_type = '{$product_type}';
							parent::__construct(\$product);
						}
						
						public function get_type() {
							return '{$product_type}';
						}
					}
				";

				eval($class_definition);
			}
			
			return $class_name;
		}
		
		// Return the original classname for other product types
		return $classname;
	}

	/**
	 * Checks whether the current save request is valid
	 * Possible errors are triggering save() for autosave requests
	 * or performing post save outside of the post edit page (like Quick Edit)
	 *
	 * @return bool
	 */
	public function is_valid_save()
	{
		$params = func_get_args();
		$post_id = $params[0];


		return $this->is_valid_attach_for_object($post_id);
	}

	/**
	 * Perform save operation after successful is_valid_save() check.
	 * The call is propagated to all fields in the container.
	 *
	 * @param int $post_id ID of the post against which save() is ran
	 */
	public function save($post_id = null)
	{
		// Unhook action to garantee single save
		remove_action('save_post', array($this, '_save'));

		$this->set_post_id($post_id);

		foreach ($this->fields as $field) {
			$field->set_value_from_input(Helper::input());
			$field->save();
		}

		do_action('carbon_fields_woo_meta_container_saved', $post_id, $this);
	}

	/**
	 * Get environment array for page request (in admin)
	 *
	 * @return array
	 */
	protected function get_environment_for_request()
	{
		global $pagenow;



		$input = stripslashes_deep($_GET);
		$request_post_type = isset($input['post_type']) ? $input['post_type'] : '';
		$post_type = '';

		if ($this->post_id) {
			$post_type = get_post_type($this->post_id);
		} elseif (!empty($request_post_type)) {
			$post_type = $request_post_type;
		} elseif ($pagenow === 'post-new.php') {
			$post_type = 'post';
		}

		$post = get_post($this->post_id);
		$post = $post ? $post : null;
		$environment = array(
			'post_id' => $post ? $post->ID : 0,
			'post_type' => $post ? $post->post_type : $post_type,
			'post' => $post,
		);
		return $environment;
	}

	/**
	 * Perform checks whether the container should be attached during the current request
	 *
	 * @return bool True if the container is allowed to be attached
	 */
	public function is_valid_attach_for_request()
	{
		global $pagenow;


		return $this->static_conditions_pass();
	}

	/**
	 * Get environment array for object id
	 *
	 * @return array
	 */
	protected function get_environment_for_object($object_id)
	{
		$post = get_post(intval($object_id));
		$post_type = $post->post_type;

		if (wp_is_post_revision($post) !== false) {
			$post = get_post(intval($post->post_parent));
			$post_type = $post->post_type;
		}

		$environment = array(
			'post_id' => $post->ID,
			'post' => $post,
			'post_type' => $post_type,
		);
		return $environment;
	}

	/**
	 * Check container attachment rules against object id
	 *
	 * @param int $object_id
	 * @return bool
	 */
	public function is_valid_attach_for_object($object_id = null)
	{
		$post = get_post(intval($object_id));

		if (!$post) {
			return false;
		}

		return $this->all_conditions_pass(intval($post->ID));
	}

	/**
	 * Add meta box for each of the container post types
	 */
	public function attach()
	{

	}


	/**
	 * Output the container markup
	 */
	public function render()
	{
		include __DIR__ . '/../templates/woo_meta.php';
	}

	/**
	 * Set the post ID the container will operate with.
	 *
	 * @param int $post_id
	 */
	public function set_post_id($post_id)
	{
		$this->post_id = $post_id;
		$this->get_datastore()->set_object_id($post_id);

		foreach ($this->fields as $field) {
			$datastore = $field->get_datastore();
			if ($datastore->get_object_id() === 0) {
				$datastore->set_object_id($post_id);
			}
		}
	}


	/**
	 * Sets the meta box container context
	 *
	 * @see https://codex.wordpress.org/Function_Reference/add_meta_box
	 * @param string $context ('normal', 'advanced', 'side' or the custom `carbon_fields_after_title`)
	 */
	public function set_context($context)
	{
		$this->settings['meta_box_context'] = $context;
		return $this;
	}

	/**
	 * Sets the meta box container priority
	 *
	 * @see https://codex.wordpress.org/Function_Reference/add_meta_box
	 * @param string $priority ('high', 'core', 'default' or 'low')
	 */
	public function set_priority($priority)
	{
		$this->settings['meta_box_priority'] = $priority;
		return $this;
	}

	public function set_revisions_disabled($revisions_disabled)
	{
		$this->revisions_disabled = $revisions_disabled;
		return $this;
	}

	public function get_revisions_disabled()
	{
		return $this->revisions_disabled;
	}
}