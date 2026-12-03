<?php
/**
 * Plugin Name: Mservice Core
 * Description: Ядро на Mservice ERP. Версия 0.2: единен регистър на ставките (труд и машини) с изчисляване на цена на машинен час, диагностика на плъгините и таблиците и анализ на несъответствията в себестойността. Само чете данните на другите плъгини, нищо в тях не променя.
 * Version: 0.2.0
 * Author: Mservice
 * Requires at least: 6.2
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Mservice_Core {

	const VERSION   = '0.2.0';
	const OPT_RATES = 'mcore_rates';     // v0.1, само се чете за миграция
	const OPT_CFG   = 'mcore_rates_v2';  // v0.2
	const CAP       = 'manage_options';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_mcore_save_rates', array( __CLASS__, 'save_rates' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Данни                                                              */
	/* ------------------------------------------------------------------ */

	/** Машини, за които се смята цена на машинен час. */
	public static function machine_keys() {
		return array(
			'co2_laser'           => 'CO2 лазер (40W)',
			'fiber_laser'         => 'Файбър лазер (Bodor)',
			'heat_press'          => 'Термопреса',
			'sublimation_printer' => 'Принтер за сублимация',
			'plotter'             => 'Плотер',
		);
	}

	private static function parse_num( $raw ) {
		$v = (float) str_replace( ',', '.', trim( (string) $raw ) );
		if ( ! is_finite( $v ) ) {
			return 0.0;
		}
		return min( 10000000.0, max( 0.0, round( $v, 4 ) ) );
	}

	private static function empty_machine() {
		return array( 'price' => 0.0, 'life_h' => 0.0, 'kw' => 0.0, 'cons_h' => 0.0, 'manual' => 0.0 );
	}

	/** Записаната конфигурация. Ако още няма v2, чете старите ставки от v0.1 (без да пише). */
	public static function get_config() {
		$cfg = get_option( self::OPT_CFG, null );
		$out = array( 'labor' => 0.0, 'kwh' => 0.0, 'machines' => array() );
		foreach ( self::machine_keys() as $k => $label ) {
			$out['machines'][ $k ] = self::empty_machine();
		}
		if ( is_array( $cfg ) ) {
			$out['labor'] = isset( $cfg['labor'] ) ? self::parse_num( $cfg['labor'] ) : 0.0;
			$out['kwh']   = isset( $cfg['kwh'] ) ? self::parse_num( $cfg['kwh'] ) : 0.0;
			foreach ( self::machine_keys() as $k => $label ) {
				if ( isset( $cfg['machines'][ $k ] ) && is_array( $cfg['machines'][ $k ] ) ) {
					foreach ( self::empty_machine() as $f => $zero ) {
						$out['machines'][ $k ][ $f ] = isset( $cfg['machines'][ $k ][ $f ] ) ? self::parse_num( $cfg['machines'][ $k ][ $f ] ) : 0.0;
					}
				}
			}
			return $out;
		}
		$old = get_option( self::OPT_RATES, array() );
		if ( is_array( $old ) ) {
			$out['labor'] = isset( $old['labor'] ) ? self::parse_num( $old['labor'] ) : 0.0;
			foreach ( self::machine_keys() as $k => $label ) {
				if ( isset( $old[ $k ] ) ) {
					$out['machines'][ $k ]['manual'] = self::parse_num( $old[ $k ] );
				}
			}
		}
		return $out;
	}

	/**
	 * Цена на машинен час.
	 * Ръчна ставка (ако е попълнена) има предимство. Иначе: цена ÷ часове живот
	 * + мощност × цена на kWh + консумативи на час. Без цена и часове живот
	 * амортизацията е неизвестна и не се връща число (не се показва само токът).
	 *
	 * @return array{rate:?float,source:string,missing:string[]}
	 */
	public static function compute_machine_rate( array $m, $kwh ) {
		$m = array_merge( self::empty_machine(), $m );
		if ( $m['manual'] > 0 ) {
			return array( 'rate' => (float) $m['manual'], 'source' => 'ръчно', 'missing' => array() );
		}
		if ( $m['price'] <= 0 || $m['life_h'] <= 0 ) {
			return array( 'rate' => null, 'source' => '', 'missing' => array( 'цена и часове живот' ) );
		}
		$missing = array();
		if ( $m['kw'] <= 0 ) {
			$missing[] = 'ток';
		} elseif ( $kwh <= 0 ) {
			$missing[] = 'цена на kWh';
		}
		if ( $m['cons_h'] <= 0 ) {
			$missing[] = 'консумативи';
		}
		$rate = $m['price'] / $m['life_h'] + $m['kw'] * $kwh + $m['cons_h'];
		return array( 'rate' => round( $rate, 4 ), 'source' => 'изчислено', 'missing' => $missing );
	}

	/** Ефективни ставки в € на час за труд и машини; 0 = не е зададена. */
	public static function get_rates() {
		$cfg = self::get_config();
		$out = array( 'labor' => (float) $cfg['labor'] );
		foreach ( self::machine_keys() as $k => $label ) {
			$r         = self::compute_machine_rate( $cfg['machines'][ $k ], $cfg['kwh'] );
			$out[ $k ] = null === $r['rate'] ? 0.0 : (float) $r['rate'];
		}
		return $out;
	}

	/** Ставките на модула за оферти (mservice-admin), само за четене. */
	public static function mpq_rates() {
		$s = get_option( 'mpq_settings', array() );
		if ( ! is_array( $s ) ) {
			$s = array();
		}
		$per_min = array(
			'co2_engrave_rate_min'   => 'CO2 гравиране',
			'co2_cut_rate_min'       => 'CO2 рязане',
			'co2_mark_rate_min'      => 'CO2 маркиране',
			'fiber_engrave_rate_min' => 'Файбър гравиране',
			'plotter_rate_min'       => 'Плотер',
		);
		$rows = array();
		if ( isset( $s['labor_hourly_rate'] ) ) {
			$rows[] = array( 'label' => 'Труд (сглобяване)', 'per_hour' => (float) $s['labor_hourly_rate'], 'raw' => '' );
		}
		foreach ( $per_min as $k => $label ) {
			if ( isset( $s[ $k ] ) ) {
				$rows[] = array(
					'label'    => $label,
					'per_hour' => (float) $s[ $k ] * 60,
					'raw'      => self::money( (float) $s[ $k ] ) . ' €/мин',
				);
			}
		}
		return $rows;
	}

	/**
	 * Какво би струвал един час, ако компонентът е в минути или часове.
	 * За други единици (бр., операция) часова цена няма: връща null.
	 */
	public static function implied_hourly( $unit_code, $unit_cost ) {
		$cost = (float) $unit_cost;
		if ( 'minute' === $unit_code ) {
			return $cost * 60;
		}
		if ( 'hour' === $unit_code ) {
			return $cost;
		}
		return null;
	}

	/** Таблици, в които пишат плъгини, които не са им собственици (по статичен анализ на кода). */
	public static function watched_tables() {
		return array(
			'mprod_components'   => array( 'm-production-inventory', 5 ),
			'mprod_movements'    => array( 'm-production-inventory', 3 ),
			'mprod_recipes'      => array( 'm-production-inventory', 1 ),
			'mhub_products'      => array( 'm-central-hub', 4 ),
			'mhub_product_sites' => array( 'm-central-hub', 4 ),
			'mhub_sku_registry'  => array( 'm-central-hub', 3 ),
			'mhub_orders'        => array( 'm-central-hub', 2 ),
			'mhub_sync_log'      => array( 'm-central-hub', 2 ),
			'minvoice_expenses'  => array( 'm-invoice-bg-bridge', 2 ),
			'minvoice_sales'     => array( 'm-invoice-bg-bridge', 1 ),
		);
	}

	private static function money( $v ) {
		return number_format_i18n( (float) $v, 2 );
	}

	private static function table_exists( $table ) {
		global $wpdb;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/* ------------------------------------------------------------------ */
	/* Меню                                                               */
	/* ------------------------------------------------------------------ */

	public static function menu() {
		add_menu_page( 'Mservice Core', 'Mservice Core', self::CAP, 'mcore', array( __CLASS__, 'page_rates' ), 'dashicons-admin-generic', 58 );
		add_submenu_page( 'mcore', 'Ставки', 'Ставки', self::CAP, 'mcore', array( __CLASS__, 'page_rates' ) );
		add_submenu_page( 'mcore', 'Анализ на труда', 'Анализ на труда', self::CAP, 'mcore-labor', array( __CLASS__, 'page_labor' ) );
		add_submenu_page( 'mcore', 'Диагностика', 'Диагностика', self::CAP, 'mcore-diag', array( __CLASS__, 'page_diag' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Ставки                                                             */
	/* ------------------------------------------------------------------ */

	public static function save_rates() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Forbidden', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'mcore_save_rates' );

		$labor  = isset( $_POST['labor'] ) ? self::parse_num( wp_unslash( $_POST['labor'] ) ) : 0.0;
		$kwh    = isset( $_POST['kwh'] ) ? self::parse_num( wp_unslash( $_POST['kwh'] ) ) : 0.0;
		$posted = ( isset( $_POST['machine'] ) && is_array( $_POST['machine'] ) ) ? wp_unslash( $_POST['machine'] ) : array();

		$machines = array();
		foreach ( self::machine_keys() as $k => $label ) {
			$row = ( isset( $posted[ $k ] ) && is_array( $posted[ $k ] ) ) ? $posted[ $k ] : array();
			$machines[ $k ] = array();
			foreach ( self::empty_machine() as $f => $zero ) {
				$machines[ $k ][ $f ] = isset( $row[ $f ] ) ? self::parse_num( $row[ $f ] ) : 0.0;
			}
		}
		update_option( self::OPT_CFG, array( 'labor' => $labor, 'kwh' => $kwh, 'machines' => $machines ), false );

		wp_safe_redirect( add_query_arg( array( 'page' => 'mcore', 'saved' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function page_rates() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$cfg = self::get_config();
		?>
		<div class="wrap">
			<h1>Ставки: един източник за труд и машини</h1>
			<?php if ( ! empty( $_GET['saved'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p>Ставките са запазени.</p></div>
			<?php endif; ?>
			<p>Тук се държат ставките на труда и машините. В тази версия те <strong>не променят</strong> цените в рецептите и офертите, а само служат за сравнение в „Анализ на труда“.</p>
			<p><strong>Правило:</strong> цената на машинен час включва само машината (амортизация, ток, консумативи). Трудът на оператора е отделно, по неговите реални минути, така че никога не се брои два пъти.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="mcore_save_rates">
				<?php wp_nonce_field( 'mcore_save_rates' ); ?>

				<h2>Общи</h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="mcore-labor">Труд (€ на час)</label></th>
						<td>
							<input type="number" min="0" step="0.01" class="small-text" id="mcore-labor" name="labor" value="<?php echo esc_attr( (string) $cfg['labor'] ); ?>">
							<?php if ( $cfg['labor'] <= 0 ) : ?><span class="description">не е зададена</span><?php else : ?><span class="description">= <?php echo esc_html( self::money( $cfg['labor'] / 60 ) ); ?> € на минута</span><?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="mcore-kwh">Ток (€ за kWh)</label></th>
						<td>
							<input type="number" min="0" step="0.001" class="small-text" id="mcore-kwh" name="kwh" value="<?php echo esc_attr( (string) $cfg['kwh'] ); ?>">
							<span class="description">Вземи го от последната фактура, с всички такси.</span>
						</td>
					</tr>
				</table>

				<h2>Машини</h2>
				<table class="widefat striped">
					<thead>
						<tr>
							<th>Машина</th>
							<th>Цена на машината (€)</th>
							<th>Часове реална работа през живота</th>
							<th>Реална мощност (kW)</th>
							<th>Консумативи (€ на час)</th>
							<th>Ръчна ставка (€/ч)</th>
							<th>Резултат</th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( self::machine_keys() as $k => $label ) :
						$m = $cfg['machines'][ $k ];
						$r = self::compute_machine_rate( $m, $cfg['kwh'] );
						?>
						<tr>
							<td><strong><?php echo esc_html( $label ); ?></strong></td>
							<td><input type="number" min="0" step="0.01" class="small-text" name="machine[<?php echo esc_attr( $k ); ?>][price]" value="<?php echo esc_attr( (string) $m['price'] ); ?>"></td>
							<td><input type="number" min="0" step="1" class="small-text" name="machine[<?php echo esc_attr( $k ); ?>][life_h]" value="<?php echo esc_attr( (string) $m['life_h'] ); ?>"></td>
							<td><input type="number" min="0" step="0.01" class="small-text" name="machine[<?php echo esc_attr( $k ); ?>][kw]" value="<?php echo esc_attr( (string) $m['kw'] ); ?>"></td>
							<td><input type="number" min="0" step="0.01" class="small-text" name="machine[<?php echo esc_attr( $k ); ?>][cons_h]" value="<?php echo esc_attr( (string) $m['cons_h'] ); ?>"></td>
							<td><input type="number" min="0" step="0.01" class="small-text" name="machine[<?php echo esc_attr( $k ); ?>][manual]" value="<?php echo esc_attr( (string) $m['manual'] ); ?>"></td>
							<td>
								<?php if ( null === $r['rate'] ) : ?>
									<span class="description">непълно: липсват <?php echo esc_html( implode( ', ', $r['missing'] ) ); ?></span>
								<?php else : ?>
									<strong><?php echo esc_html( self::money( $r['rate'] ) ); ?> €/ч</strong>
									<span class="description">(<?php echo esc_html( self::money( $r['rate'] / 60 ) ); ?> €/мин, <?php echo esc_html( $r['source'] ); ?>)</span>
									<?php if ( ! empty( $r['missing'] ) ) : ?>
										<br><span class="description">без: <?php echo esc_html( implode( ', ', $r['missing'] ) ); ?>. Числото е занижено.</span>
									<?php endif; ?>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<p class="description">
					<strong>Цена:</strong> колкото си платил за машината. <strong>Часове живот:</strong> за колко часа реална работа (не календарни) я очакваш, виж документацията или попитай продавача. <strong>Мощност:</strong> консумацията на цялата установка, с охлаждане, вентилатор и компресор, не само на лазера. <strong>Консумативи на час:</strong> цената на нещо, което се сменя, разделена на часовете му живот (при CO2 лазер това е най-вече тръбата). Ръчна ставка, ако е попълнена, има предимство пред изчислението.
				</p>
				<?php submit_button( 'Запази ставките' ); ?>
			</form>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Анализ на труда                                                    */
	/* ------------------------------------------------------------------ */

	public static function page_labor() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		global $wpdb;
		$components = $wpdb->prefix . 'mprod_components';
		$recipes    = $wpdb->prefix . 'mprod_recipes';
		$rates      = self::get_rates();
		$cfg        = self::get_config();
		$mpq        = self::mpq_rates();
		?>
		<div class="wrap">
			<h1>Анализ на труда и машините</h1>
			<p>Само чете. Показва кои компоненти в рецептите са труд, процес или режиен разход, с каква единица и цена са въведени и какво се получава на час, за да се види къде ставките не си съвпадат.</p>

			<h2>Ставки в ядрото (Mservice Core)</h2>
			<table class="widefat striped" style="max-width:640px">
				<thead><tr><th>Какво</th><th>€ на час</th><th>Откъде</th></tr></thead>
				<tbody>
					<tr>
						<td>Труд</td>
						<td><?php echo $rates['labor'] > 0 ? esc_html( self::money( $rates['labor'] ) ) : '—'; ?></td>
						<td><?php echo $rates['labor'] > 0 ? 'ръчно' : 'не е зададена'; ?></td>
					</tr>
					<?php foreach ( self::machine_keys() as $k => $label ) :
						$r = self::compute_machine_rate( $cfg['machines'][ $k ], $cfg['kwh'] );
						?>
						<tr>
							<td><?php echo esc_html( $label ); ?></td>
							<td><?php echo null === $r['rate'] ? '—' : esc_html( self::money( $r['rate'] ) ); ?></td>
							<td><?php echo null === $r['rate'] ? 'непълно' : esc_html( $r['source'] . ( empty( $r['missing'] ) ? '' : ', без ' . implode( ', ', $r['missing'] ) ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<h2>Ставки в модула за оферти</h2>
			<?php if ( empty( $mpq ) ) : ?>
				<p>Модулът за оферти още няма записани настройки (ползва вградените стойности по подразбиране).</p>
			<?php else : ?>
				<table class="widefat striped" style="max-width:640px">
					<thead><tr><th>Какво</th><th>Въведено</th><th>= € на час</th></tr></thead>
					<tbody>
					<?php foreach ( $mpq as $r ) : ?>
						<tr>
							<td><?php echo esc_html( $r['label'] ); ?></td>
							<td><?php echo esc_html( $r['raw'] ); ?></td>
							<td><?php echo esc_html( self::money( $r['per_hour'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<?php
				$machine_hours = array();
				foreach ( $mpq as $r ) {
					if ( '' !== $r['raw'] ) {
						$machine_hours[] = round( $r['per_hour'], 4 );
					}
				}
				if ( count( $machine_hours ) > 1 && 1 === count( array_unique( $machine_hours ) ) ) :
					?>
					<div class="notice notice-warning inline"><p><strong>Внимание:</strong> всички машини в офертите имат една и съща цена (<?php echo esc_html( self::money( $machine_hours[0] ) ); ?> € на час). Най-вероятно не са настройвани и са стойностите по подразбиране.</p></div>
				<?php endif; ?>
			<?php endif; ?>

			<h2>Компоненти в рецептите: труд, процес, режиен разход</h2>
			<?php if ( ! self::table_exists( $components ) || ! self::table_exists( $recipes ) ) : ?>
				<div class="notice notice-error inline"><p>Таблиците на M Production &amp; Inventory не са намерени. Провери дали плъгинът е активен.</p></div>
			<?php else : ?>
				<?php
				$rows = $wpdb->get_results(
					"SELECT c.id, c.name, c.component_type, c.unit_code, c.unit_cost, c.active, COUNT(r.id) AS recipe_count
					 FROM `{$components}` c
					 LEFT JOIN `{$recipes}` r ON r.component_id = c.id
					 WHERE c.component_type IN ('labor','service','overhead')
					 GROUP BY c.id, c.name, c.component_type, c.unit_code, c.unit_cost, c.active
					 ORDER BY c.component_type, c.name"
				);
				$labor_ref = $rates['labor'] > 0 ? $rates['labor'] : 0.0;
				?>
				<?php if ( empty( $rows ) ) : ?>
					<p>Няма компоненти от тези видове. Значи трудът не е вкаран в рецептите.</p>
				<?php else : ?>
					<table class="widefat striped">
						<thead>
							<tr><th>Компонент</th><th>Вид</th><th>Единица</th><th>Цена на единица</th><th>= € на час</th><th>В рецепти</th><th>Бележка</th></tr>
						</thead>
						<tbody>
						<?php foreach ( $rows as $r ) :
							$hourly = self::implied_hourly( (string) $r->unit_code, $r->unit_cost );
							$note   = '';
							if ( null === $hourly ) {
								$note = 'Не е във време: не може да се сравни с часова ставка.';
							} elseif ( 'labor' === $r->component_type && $labor_ref > 0 && abs( $hourly - $labor_ref ) > $labor_ref * 0.10 ) {
								$note = 'Различава се с над 10% от ставката за труд (' . self::money( $labor_ref ) . ' €/ч).';
							} elseif ( 'labor' === $r->component_type && $labor_ref <= 0 ) {
								$note = 'Няма зададена ставка за труд за сравнение.';
							}
							if ( ! (int) $r->active ) {
								$note = trim( 'Неактивен. ' . $note );
							}
							?>
							<tr>
								<td><?php echo esc_html( $r->name ); ?></td>
								<td><?php echo esc_html( $r->component_type ); ?></td>
								<td><?php echo esc_html( $r->unit_code ); ?></td>
								<td><?php echo esc_html( self::money( $r->unit_cost ) ); ?></td>
								<td><?php echo null === $hourly ? '—' : esc_html( self::money( $hourly ) ); ?></td>
								<td><?php echo (int) $r->recipe_count; ?></td>
								<td><?php echo esc_html( $note ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			<?php endif; ?>

			<h2>Покритие: колко продукти имат рецепта</h2>
			<?php
			$prod = $wpdb->prefix . 'mhub_products';
			if ( self::table_exists( $prod ) && self::table_exists( $recipes ) && self::table_exists( $components ) ) :
				$total       = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$prod}` WHERE active = 1" );
				$with_recipe = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT r.hub_product_id) FROM `{$recipes}` r INNER JOIN `{$prod}` p ON p.id = r.hub_product_id WHERE p.active = 1" );
				$with_labor  = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT r.hub_product_id) FROM `{$recipes}` r INNER JOIN `{$prod}` p ON p.id = r.hub_product_id INNER JOIN `{$components}` c ON c.id = r.component_id WHERE p.active = 1 AND c.component_type IN ('labor','service','overhead')" );
				?>
				<table class="widefat striped" style="max-width:640px">
					<tbody>
						<tr><td>Активни продукти в хъба</td><td><strong><?php echo esc_html( number_format_i18n( $total ) ); ?></strong></td></tr>
						<tr><td>Имат рецепта (поне един ред)</td><td><strong><?php echo esc_html( number_format_i18n( $with_recipe ) ); ?></strong></td></tr>
						<tr><td>Имат ред за труд, процес или режиен разход</td><td><strong><?php echo esc_html( number_format_i18n( $with_labor ) ); ?></strong></td></tr>
						<tr><td>Без рецепта: себестойността им не се смята</td><td><strong><?php echo esc_html( number_format_i18n( max( 0, $total - $with_recipe ) ) ); ?></strong></td></tr>
					</tbody>
				</table>
			<?php else : ?>
				<p>Липсват таблици на хъба или на M Production &amp; Inventory, покритието не може да се покаже.</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Диагностика                                                        */
	/* ------------------------------------------------------------------ */

	public static function page_diag() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		global $wpdb;
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all     = get_plugins();
		$plugins = array();
		foreach ( $all as $file => $data ) {
			$dir = strtok( $file, '/' );
			if ( 0 === strpos( $dir, 'mservice-' ) || 0 === strpos( $dir, 'm-' ) || 0 === strpos( $dir, 'maxpen-' ) ) {
				$plugins[ $file ] = $data;
			}
		}
		ksort( $plugins );
		?>
		<div class="wrap">
			<h1>Диагностика</h1>
			<p>Само чете. Плъгини на Mservice, и таблици, в които пишат плъгини, различни от собственика им. Броят писачи е ориентировъчен (статичен анализ на кода, не е измерване на живо).</p>

			<h2>Плъгини (<?php echo (int) count( $plugins ); ?>)</h2>
			<table class="widefat striped">
				<thead><tr><th>Плъгин</th><th>Версия</th><th>Състояние</th></tr></thead>
				<tbody>
				<?php foreach ( $plugins as $file => $data ) : ?>
					<tr>
						<td><?php echo esc_html( $data['Name'] ); ?> <code><?php echo esc_html( $file ); ?></code></td>
						<td><?php echo esc_html( $data['Version'] ); ?></td>
						<td><?php echo is_plugin_active( $file ) ? 'активен' : 'неактивен'; ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<h2>Таблици с чужди писачи</h2>
			<table class="widefat striped">
				<thead><tr><th>Таблица</th><th>Собственик</th><th>Съществува</th><th>Редове</th><th>Чужди писачи</th></tr></thead>
				<tbody>
				<?php foreach ( self::watched_tables() as $suffix => $info ) :
					$table  = $wpdb->prefix . $suffix;
					$exists = self::table_exists( $table );
					$count  = $exists ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" ) : 0;
					?>
					<tr>
						<td><code><?php echo esc_html( $suffix ); ?></code></td>
						<td><?php echo esc_html( $info[0] ); ?></td>
						<td><?php echo $exists ? 'да' : 'НЕ'; ?></td>
						<td><?php echo $exists ? esc_html( number_format_i18n( $count ) ) : '—'; ?></td>
						<td><?php echo (int) $info[1]; ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}

Mservice_Core::init();
