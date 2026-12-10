<?php
/**
 * Shared layout: opening markup with sidebar navigation.
 *
 * @package WPRAT
 * @var string $slug  Current page slug.
 * @var array  $pages Page registry.
 * @var array  $page  Current page.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap wprat-wrap">
	<h1 class="screen-reader-text"><?php echo esc_html( $page[0] ); ?></h1>
	<div class="wprat-app" data-page="<?php echo esc_attr( $slug ); ?>">
		<aside class="wprat-sidebar" aria-label="<?php esc_attr_e( 'REST API Toolkit navigation', 'wp-rest-api-toolkit' ); ?>">
			<div class="wprat-brand">
				<img class="wprat-brand__logo" src="<?php echo esc_url( WPRAT_URL . 'assets/images/icon.svg' ); ?>" alt="" width="34" height="34">
				<span class="wprat-brand__text">
					<strong><?php esc_html_e( 'REST API Toolkit', 'wp-rest-api-toolkit' ); ?></strong>
					<small>v<?php echo esc_html( WPRAT_VERSION ); ?></small>
				</span>
			</div>
			<nav class="wprat-nav">
				<?php
				$wprat_nav_groups = \WPRAT\Admin\Menu::groups();
				$wprat_nav_last   = null;
				foreach ( $pages as $wprat_nav_slug => $wprat_nav_page ) :
					if ( $wprat_nav_page[3] !== $wprat_nav_last ) :
						$wprat_nav_last = $wprat_nav_page[3];
						if ( '' !== $wprat_nav_groups[ $wprat_nav_last ] ) :
							?>
							<span class="wprat-nav__group"><?php echo esc_html( $wprat_nav_groups[ $wprat_nav_last ] ); ?></span>
							<?php
						endif;
					endif;
					?>
					<a class="wprat-nav__item<?php echo $wprat_nav_slug === $slug ? ' is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $wprat_nav_slug ) ); ?>"<?php echo $wprat_nav_slug === $slug ? ' aria-current="page"' : ''; ?>>
						<span class="dashicons dashicons-<?php echo esc_attr( $wprat_nav_page[2] ); ?>" aria-hidden="true"></span>
						<span><?php echo esc_html( $wprat_nav_page[0] ); ?></span>
					</a>
				<?php endforeach; ?>
			</nav>
			<div class="wprat-sidebar__foot">
				<a href="<?php echo esc_url( rest_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open REST index', 'wp-rest-api-toolkit' ); ?> ↗</a>
			</div>
		</aside>
		<main class="wprat-main" id="wprat-main">
			<header class="wprat-header">
				<div>
					<h2 class="wprat-header__title"><?php echo esc_html( $page[0] ); ?></h2>
					<p class="wprat-header__sub"><code><?php echo esc_html( untrailingslashit( rest_url() ) ); ?></code></p>
				</div>
				<div class="wprat-header__actions" id="wprat-header-actions"></div>
			</header>
