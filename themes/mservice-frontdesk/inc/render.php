<?php
/**
 * Обвивка, табло, страница „Модули“, изпълнение на екран.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function mfd_dispatch() {
	if ( ! is_user_logged_in() ) {
		wp_safe_redirect( wp_login_url( mfd_current_url() ) );
		exit;
	}
	global $wp;
	$request = isset( $wp->request ) ? (string) $wp->request : '';
	// mfd_partner: външен партньор – влиза в обвивката, но вижда само модулите, чиито права има (останалите искат mfd_use).
	if ( ! current_user_can( 'mfd_use' ) && ! current_user_can( 'mfd_partner' ) ) {
		status_header( 403 );
		mfd_shell( 'Нямате достъп', function () {
			echo '<div class="mfd-alert mfd-alert-err">Профилът ви няма достъп до Frontdesk. Свържете се с администратор.</div>';
		}, array(), '' );
		return;
	}
	$modules = mfd_get_modules();
	$route   = mfd_resolve_route(
		(string) get_query_var( 'mfd_module' ),
		(string) get_query_var( 'mfd_screen' ),
		$modules,
		'current_user_can',
		$request
	);
	$active = '';
	switch ( $route['view'] ) {
		case 'dashboard':
			mfd_shell( 'Табло', 'mfd_view_dashboard', $modules, 'dashboard' );
			break;
		case 'modules':
			if ( ! current_user_can( 'mfd_use' ) ) { // външен партньор не вижда вътрешния списък с модули
				status_header( 403 );
				mfd_shell( 'Нямате достъп', function () {
					echo '<div class="mfd-alert mfd-alert-err">Нямате право да виждате този екран.</div>';
				}, $modules, '' );
				break;
			}
			mfd_shell( 'Модули', 'mfd_view_modules', $modules, 'modules' );
			break;
		case 'screen':
			$active = $route['module']['slug'] . '/' . $route['screen']['slug'];
			mfd_shell( $route['module']['title'] . ' · ' . $route['screen']['title'], function () use ( $route ) {
				mfd_run_screen( $route['screen'] );
			}, $modules, $active );
			break;
		case 'forbidden':
			status_header( 403 );
			mfd_shell( 'Нямате достъп', function () {
				echo '<div class="mfd-alert mfd-alert-err">Нямате право да виждате този екран.</div>';
			}, $modules, '' );
			break;
		default:
			status_header( 404 );
			mfd_shell( 'Не е намерено', function () {
				echo '<div class="mfd-empty"><p>Тази страница не съществува.</p><a class="mfd-btn" href="' . esc_url( home_url( '/' ) ) . '">Към таблото</a></div>';
			}, $modules, '' );
	}
}

/** Изпълнява екран на модул; грешка в плъгин не събаря обвивката. */
function mfd_run_screen( array $screen ) {
	$level = ob_get_level();
	ob_start();
	try {
		call_user_func( $screen['callback'] );
		$out = ob_get_clean();
		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput -- изходът е на модула, той отговаря за екраниране
	} catch ( \Throwable $e ) {
		while ( ob_get_level() > $level ) {
			ob_end_clean();
		}
		error_log( 'Frontdesk: грешка в екран „' . $screen['slug'] . '“: ' . $e->getMessage() );
		echo '<div class="mfd-alert mfd-alert-err">Този екран предизвика грешка и не може да се покаже. Подробности има в журнала на сървъра.</div>';
	}
}

function mfd_shell( $title, $content, array $modules, $active ) {
	add_filter( 'pre_get_document_title', function () use ( $title ) {
		return $title . ' · Frontdesk';
	} );
	$user = wp_get_current_user();
	?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<?php mfd_pwa_head(); ?>
<?php wp_head(); ?>
</head>
<body class="mfd-body">
<div class="mfd-layout">
	<aside class="mfd-side" id="mfd-side">
		<div class="mfd-brand">Mservice <span>Frontdesk</span></div>
		<nav class="mfd-nav" aria-label="Основно меню" data-fav-url="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'mfd_fav' ) ); ?>">
			<a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="<?php echo 'dashboard' === $active ? 'is-on' : ''; ?>"><i>⌂</i>Табло</a>
			<?php echo mfd_nav_modules_html( $modules, $active, mfd_fav_get( get_current_user_id() ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<a href="<?php echo esc_url( mfd_url( 'frontdesk', 'modules' ) ); ?>" class="<?php echo 'modules' === $active ? 'is-on' : ''; ?>"><i>▦</i>Модули</a>
			<?php if ( current_user_can( 'manage_options' ) ) : ?>
				<a href="<?php echo esc_url( admin_url() ); ?>"><i>⚙</i>WP админ</a>
			<?php endif; ?>
			<a href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>"><i>⎋</i>Изход</a>
		</nav>
		<div class="mfd-user"><?php echo esc_html( $user->display_name ); ?></div>
		<button type="button" class="mfd-btn mm-alt mfd-install" id="mfd-install" hidden>Инсталирай приложението</button>
	</aside>
	<div class="mfd-main">
		<header class="mfd-top">
			<button type="button" class="mfd-burger" aria-controls="mfd-side" aria-expanded="false" aria-label="Меню">☰</button>
			<h1><?php echo esc_html( $title ); ?></h1>
		</header>
		<main class="mfd-content">
			<?php call_user_func( $content ); ?>
		</main>
	</div>
</div>
<?php wp_footer(); ?>
</body>
</html>
<?php
}

function mfd_view_dashboard() {
	$user = wp_get_current_user();
	$h    = (int) wp_date( 'G' );
	$hi   = $h < 12 ? 'Добро утро' : ( $h < 18 ? 'Добър ден' : 'Добър вечер' );
	echo '<p class="mfd-lead">' . esc_html( $hi . ', ' . $user->display_name ) . '.</p>';
	$modules = mfd_get_modules();
	$shown   = 0;
	echo '<div class="mfd-grid">';
	foreach ( mfd_get_cards() as $c ) {
		if ( ! current_user_can( $c['capability'] ) ) {
			continue;
		}
		if ( '' !== $c['module'] && ( ! isset( $modules[ $c['module'] ] ) || ! current_user_can( $modules[ $c['module'] ]['capability'] ) ) ) {
			continue;
		}
		$shown++;
		$tag = '' !== $c['url'] ? 'a' : 'div';
		echo '<' . $tag . ' class="mfd-card"' . ( 'a' === $tag ? ' href="' . esc_url( $c['url'] ) . '"' : '' ) . '>';
		echo '<span class="mfd-card-t">' . esc_html( $c['title'] ) . '</span>';
		if ( '' !== $c['value'] ) {
			echo '<span class="mfd-card-v">' . esc_html( $c['value'] ) . '</span>';
		}
		if ( '' !== $c['note'] ) {
			echo '<span class="mfd-card-n">' . esc_html( $c['note'] ) . '</span>';
		}
		echo '</' . $tag . '>';
	}
	echo '</div>';
	if ( 0 === $shown ) {
		echo '<div class="mfd-empty"><p>Още няма активни модули. Качете и активирайте плъгин-модул, и той ще се появи в менюто.</p>';
		if ( current_user_can( 'install_plugins' ) ) {
			echo '<a class="mfd-btn" href="' . esc_url( admin_url( 'plugin-install.php?tab=upload' ) ) . '">Качи плъгин</a>';
		}
		echo '</div>';
	}
}

function mfd_view_modules() {
	$data = mfd_get_modules( true );
	if ( $data['modules'] ) {
		echo '<table class="mfd-table"><thead><tr><th>Модул</th><th>Екрани</th><th>Право</th></tr></thead><tbody>';
		foreach ( $data['modules'] as $m ) {
			$names = array();
			foreach ( $m['screens'] as $s ) {
				$names[] = $s['title'];
			}
			echo '<tr><td>' . esc_html( $m['icon'] . ' ' . $m['title'] ) . ' <span class="mfd-badge">' . esc_html( $m['slug'] ) . '</span></td><td>' . esc_html( implode( ', ', $names ) ) . '</td><td>' . esc_html( $m['capability'] ) . '</td></tr>';
		}
		echo '</tbody></table>';
	} else {
		echo '<div class="mfd-empty"><p>Няма регистрирани модули.</p></div>';
	}
	if ( $data['problems'] ) {
		echo '<div class="mfd-alert mfd-alert-err"><strong>Пропуснати регистрации:</strong><ul>';
		foreach ( $data['problems'] as $p ) {
			echo '<li>' . esc_html( $p ) . '</li>';
		}
		echo '</ul></div>';
	}
	$example = "add_filter( 'mfd_modules', function ( \$m ) {\n\t\$m[] = array(\n\t\t'slug'    => 'materials',\n\t\t'title'   => 'Материали',\n\t\t'icon'    => '▤',\n\t\t'order'   => 10,\n\t\t'screens' => array(\n\t\t\tarray( 'slug' => 'list', 'title' => 'Списък', 'callback' => 'my_materials_list' ),\n\t\t),\n\t);\n\treturn \$m;\n} );";
	echo '<details class="mfd-details"><summary>Как плъгин се закача към Frontdesk</summary><pre class="mfd-code">' . esc_html( $example ) . '</pre></details>';
}
