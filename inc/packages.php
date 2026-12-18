<?php
/**
 * Service packages — custom post type editable in wp-admin → Packages.
 *
 * @package Credera
 */

defined( 'ABSPATH' ) || exit;

/**
 * Register the package post type (admin only, no public URLs).
 */
function cs_register_package_cpt() {
	register_post_type( 'cs_package', array(
		'labels'              => array(
			'name'          => __( 'Packages', 'credera' ),
			'singular_name' => __( 'Package', 'credera' ),
			'add_new_item'  => __( 'Add New Package', 'credera' ),
			'edit_item'     => __( 'Edit Package', 'credera' ),
			'all_items'     => __( 'All Packages', 'credera' ),
		),
		'public'              => false,
		'publicly_queryable'  => false,
		'exclude_from_search' => true,
		'show_ui'             => true,
		'show_in_menu'        => true,
		'show_in_rest'        => false,
		'menu_position'       => 25,
		'menu_icon'           => 'dashicons-car',
		'supports'            => array( 'title', 'excerpt', 'page-attributes' ),
		'capability_type'     => 'page',
		'map_meta_cap'        => true,
		'rewrite'             => false,
		'query_var'           => false,
	) );
}
add_action( 'init', 'cs_register_package_cpt' );

/**
 * Create the three default packages once.
 */
function cs_seed_packages() {
	if ( get_option( 'cs_packages_seeded' ) ) {
		return;
	}
	$existing = get_posts( array(
		'post_type'   => 'cs_package',
		'post_status' => 'any',
		'numberposts' => 1,
		'fields'      => 'ids',
	) );
	if ( ! $existing ) {
		$defaults = array(
			array(
				'title'    => 'Shower Wash',
				'excerpt'  => 'A fast, thorough exterior refresh for your daily driver.',
				'price'    => 50,
				'duration' => 30,
				'featured' => false,
				'features' => "Pre-rinse & thick foam shower\nHand wash with pH-neutral soap\nWheel & tire cleaning\nSpot-free rinse & microfiber dry",
			),
			array(
				'title'    => 'Inside & Out + Vacuum',
				'excerpt'  => 'Full interior and exterior clean with a complete vacuum.',
				'price'    => 80,
				'duration' => 60,
				'featured' => true,
				'features' => "Everything in Shower Wash\nFull interior vacuum — seats, mats & trunk\nDashboard, console & door panels wiped\nWindows cleaned inside & out\nDoor jambs cleaned\nTire shine",
			),
			array(
				'title'    => 'Full Detail + Engine & Polish',
				'excerpt'  => 'The complete treatment: inside, outside, engine bay and full body polish.',
				'price'    => 150,
				'duration' => 180,
				'featured' => false,
				'features' => "Everything in Inside & Out + Vacuum\nEngine bay degrease & dressing\nFull body machine polish\nInterior deep clean & conditioning\nWheel & rim detailing\nProtective wax finish",
			),
		);
		foreach ( $defaults as $i => $pkg ) {
			$id = wp_insert_post( array(
				'post_type'    => 'cs_package',
				'post_status'  => 'publish',
				'post_title'   => $pkg['title'],
				'post_excerpt' => $pkg['excerpt'],
				'menu_order'   => $i,
			) );
			if ( $id && ! is_wp_error( $id ) ) {
				update_post_meta( $id, '_cs_price', $pkg['price'] );
				update_post_meta( $id, '_cs_duration', $pkg['duration'] );
				update_post_meta( $id, '_cs_features', $pkg['features'] );
				update_post_meta( $id, '_cs_featured', $pkg['featured'] ? 1 : 0 );
			}
		}
	}
	update_option( 'cs_packages_seeded', 1 );
}
add_action( 'init', 'cs_seed_packages', 20 );

/**
 * Normalised package data.
 *
 * @param int|WP_Post $post Package.
 * @return array|null
 */
function cs_package_data( $post ) {
	$post = get_post( $post );
	if ( ! $post || 'cs_package' !== $post->post_type ) {
		return null;
	}
	$features = preg_split( '/\r\n|\r|\n/', (string) get_post_meta( $post->ID, '_cs_features', true ) );
	return array(
		'id'       => $post->ID,
		// Stored titles may be entity-encoded (e.g. &amp;); decode to plain text — output is escaped later.
		'name'     => wp_specialchars_decode( $post->post_title, ENT_QUOTES ),
		'desc'     => wp_specialchars_decode( $post->post_excerpt, ENT_QUOTES ),
		'price'    => (float) get_post_meta( $post->ID, '_cs_price', true ),
		'duration' => (int) get_post_meta( $post->ID, '_cs_duration', true ),
		'features' => array_values( array_filter( array_map( 'trim', $features ) ) ),
		'featured' => (bool) get_post_meta( $post->ID, '_cs_featured', true ),
		'status'   => $post->post_status,
	);
}

/**
 * Published packages, in menu order.
 *
 * @return array[]
 */
function cs_get_packages() {
	$posts = get_posts( array(
		'post_type'     => 'cs_package',
		'post_status'   => 'publish',
		'numberposts'   => 12,
		'orderby'       => array( 'menu_order' => 'ASC', 'date' => 'ASC' ),
		'no_found_rows' => true,
	) );
	return array_values( array_filter( array_map( 'cs_package_data', $posts ) ) );
}

/* ---------- Vehicle types & pricing ---------- */

/**
 * Vehicle types: surcharge on the package (sedan) price and how long one wash takes.
 * The first one is the default. Filter 'cs_vehicle_types' to change them.
 *
 * @return array[] key => { label, hint, pct, minutes }
 */
function cs_vehicle_types() {
	return apply_filters( 'cs_vehicle_types', array(
		'sedan'      => array(
			'label'   => __( 'Sedan', 'credera' ),
			'hint'    => __( 'Sedan, coupe, hatchback', 'credera' ),
			'pct'     => 0,
			'minutes' => 30,
		),
		'suv'        => array(
			'label'   => __( 'SUV', 'credera' ),
			'hint'    => __( 'SUV, crossover, minivan', 'credera' ),
			'pct'     => 20,
			'minutes' => 30,
		),
		'truck_mid'  => array(
			'label'   => __( 'Mid-size truck', 'credera' ),
			'hint'    => __( 'e.g. Tacoma, Ranger, Colorado', 'credera' ),
			'pct'     => 40,
			'minutes' => 90,
		),
		'truck_full' => array(
			'label'   => __( 'Full-size truck', 'credera' ),
			'hint'    => __( 'e.g. F-150, Silverado, Ram, Tundra', 'credera' ),
			'pct'     => 50,
			'minutes' => 90,
		),
	) );
}

/**
 * How long one wash of this vehicle type takes, in minutes.
 *
 * @param string $type Vehicle type.
 * @return int
 */
function cs_vehicle_minutes( $type ) {
	$types = cs_vehicle_types();
	return max( 0, (int) $types[ cs_vehicle_type( $type ) ]['minutes'] );
}

/**
 * "≈ 1 hr 30 min" for a vehicle type.
 *
 * @param string $type Vehicle type.
 * @return string
 */
function cs_vehicle_duration_label( $type ) {
	return '≈ ' . cs_duration_label( cs_vehicle_minutes( $type ) );
}

/**
 * A valid vehicle type key (falls back to the default type).
 *
 * @param string $type Requested type.
 * @return string
 */
function cs_vehicle_type( $type ) {
	$types = cs_vehicle_types();
	return isset( $types[ $type ] ) ? (string) $type : (string) key( $types );
}

/**
 * Label of a stored vehicle type ('' when unknown, e.g. older bookings).
 *
 * @param string $type Vehicle type.
 * @return string
 */
function cs_vehicle_label( $type ) {
	$types = cs_vehicle_types();
	return isset( $types[ $type ] ) ? $types[ $type ]['label'] : '';
}

/**
 * Package price for a vehicle type, rounded to the cent (main.js uses the same formula).
 *
 * @param float  $base Package (sedan) price.
 * @param string $type Vehicle type.
 * @return float
 */
function cs_vehicle_price( $base, $type ) {
	$types = cs_vehicle_types();
	$pct   = (float) $types[ cs_vehicle_type( $type ) ]['pct'];
	return round( (float) $base * ( 100 + $pct ) ) / 100;
}

/**
 * Human duration, e.g. 90 => "1 hr 30 min".
 *
 * @param int $minutes Minutes.
 * @return string
 */
function cs_duration_label( $minutes ) {
	$minutes = (int) $minutes;
	if ( $minutes <= 0 ) {
		return '';
	}
	$h = intdiv( $minutes, 60 );
	$m = $minutes % 60;
	$parts = array();
	if ( $h ) {
		/* translators: %d: hours. */
		$parts[] = sprintf( _n( '%d hr', '%d hrs', $h, 'credera' ), $h );
	}
	if ( $m ) {
		/* translators: %d: minutes. */
		$parts[] = sprintf( __( '%d min', 'credera' ), $m );
	}
	return implode( ' ', $parts );
}

/* ---------- Admin meta box ---------- */

/**
 * Add the details meta box.
 */
function cs_package_meta_box() {
	add_meta_box( 'cs_package_details', __( 'Package Details', 'credera' ), 'cs_render_package_meta_box', 'cs_package', 'normal', 'high' );
}
add_action( 'add_meta_boxes', 'cs_package_meta_box' );

/**
 * @param WP_Post $post Post.
 */
function cs_render_package_meta_box( $post ) {
	wp_nonce_field( 'cs_save_package', 'cs_package_nonce' );
	$price    = get_post_meta( $post->ID, '_cs_price', true );
	$features = get_post_meta( $post->ID, '_cs_features', true );
	$featured = get_post_meta( $post->ID, '_cs_featured', true );
	?>
	<p>
		<label for="cs_price"><strong><?php esc_html_e( 'Sedan price (USD)', 'credera' ); ?></strong></label><br>
		<input type="number" id="cs_price" name="cs_price" value="<?php echo esc_attr( $price ); ?>" min="0" step="0.01" required>
		<br><span class="description">
			<?php
			$cs_rates = array();
			foreach ( cs_vehicle_types() as $cs_type ) {
				if ( $cs_type['pct'] ) {
					/* translators: 1: vehicle type, 2: surcharge percent. */
					$cs_rates[] = sprintf( __( '%1$s +%2$s%%', 'credera' ), $cs_type['label'], $cs_type['pct'] );
				}
			}
			/* translators: %s: list of vehicle surcharges. */
			echo esc_html( sprintf( __( 'Other vehicles are priced automatically: %s.', 'credera' ), implode( ', ', $cs_rates ) ) );
			$cs_times = array();
			foreach ( cs_vehicle_types() as $cs_key => $cs_type ) {
				$cs_times[] = $cs_type['label'] . ' ' . cs_vehicle_duration_label( $cs_key );
			}
			/* translators: %s: list of wash times per vehicle type. */
			echo '<br>' . esc_html( sprintf( __( 'Wash time is set by vehicle type: %s.', 'credera' ), implode( ', ', $cs_times ) ) );
			?>
		</span>
	</p>
	<p>
		<label for="cs_features"><strong><?php esc_html_e( 'What\'s included (one item per line)', 'credera' ); ?></strong></label><br>
		<textarea id="cs_features" name="cs_features" rows="7" class="widefat"><?php echo esc_textarea( $features ); ?></textarea>
	</p>
	<p>
		<label><input type="checkbox" name="cs_featured" value="1" <?php checked( $featured ); ?>> <?php esc_html_e( 'Highlight as "Most Popular"', 'credera' ); ?></label>
	</p>
	<p class="description"><?php esc_html_e( 'The Excerpt is shown as the short description. Use "Order" under Page Attributes to sort packages.', 'credera' ); ?></p>
	<?php
}

/**
 * Save package meta.
 *
 * @param int $post_id Post ID.
 */
function cs_save_package_meta( $post_id ) {
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	if ( ! isset( $_POST['cs_package_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cs_package_nonce'] ) ), 'cs_save_package' ) ) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	if ( isset( $_POST['cs_price'] ) ) {
		update_post_meta( $post_id, '_cs_price', max( 0, round( (float) wp_unslash( $_POST['cs_price'] ), 2 ) ) );
	}
	if ( isset( $_POST['cs_features'] ) ) {
		update_post_meta( $post_id, '_cs_features', sanitize_textarea_field( wp_unslash( $_POST['cs_features'] ) ) );
	}
	update_post_meta( $post_id, '_cs_featured', empty( $_POST['cs_featured'] ) ? 0 : 1 );
}
add_action( 'save_post_cs_package', 'cs_save_package_meta' );

/**
 * Admin list columns.
 *
 * @param array $columns Columns.
 * @return array
 */
function cs_package_columns( $columns ) {
	$date = $columns['date'];
	unset( $columns['date'] );
	$columns['cs_price']    = __( 'Price', 'credera' );
	$columns['date']        = $date;
	return $columns;
}
add_filter( 'manage_cs_package_posts_columns', 'cs_package_columns' );

/**
 * @param string $column  Column.
 * @param int    $post_id Post ID.
 */
function cs_package_column_content( $column, $post_id ) {
	if ( 'cs_price' === $column ) {
		$base  = (float) get_post_meta( $post_id, '_cs_price', true );
		$lines = array();
		foreach ( cs_vehicle_types() as $key => $type ) {
			$lines[] = esc_html( $type['label'] . ': ' . cs_money( cs_vehicle_price( $base, $key ) ) );
		}
		echo implode( '<br>', $lines ); // phpcs:ignore WordPress.Security.EscapeOutput -- each line escaped above.
	}
}
add_action( 'manage_cs_package_posts_custom_column', 'cs_package_column_content', 10, 2 );
