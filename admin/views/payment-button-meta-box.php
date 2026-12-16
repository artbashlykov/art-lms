<?php
/**
 * Payment button settings meta box view.
 *
 * @package Art_LMS
 *
 * @var WP_Post $post
 * @var array   $meta
 * @var array   $materials
 * @var array   $presets
 * @var array   $button_access_presets
 * @var int     $access_days
 * @var string  $access_mode
 * @var string  $access_scope
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables scoped to this view.

$selected_material_ids  = $meta['material_ids'] ?? array();
$selected_materials     = Art_LMS_Admin_Payment_Button_Editor::get_selected_materials( $selected_material_ids );
$material_access_days   = isset( $meta['material_access_days'] ) && is_array( $meta['material_access_days'] ) ? $meta['material_access_days'] : array();
$materials_catalog      = $materials_catalog ?? array();
$presets                = $presets ?? Art_LMS_Payment_Buttons::get_access_day_presets();
$button_access_presets  = $button_access_presets ?? Art_LMS_Payment_Buttons::get_button_access_mode_presets();
$access_scope           = Art_LMS_Payment_Buttons::normalize_access_scope( $access_scope ?? ( $meta['access_scope'] ?? Art_LMS_Payment_Buttons::ACCESS_SCOPE_SHARED ) );
$is_per_material_access = Art_LMS_Payment_Buttons::ACCESS_SCOPE_PER_MATERIAL === $access_mode
	|| Art_LMS_Payment_Buttons::ACCESS_SCOPE_PER_MATERIAL === $access_scope;
$product_name_value     = trim( (string) ( $meta['product_name'] ?? '' ) );
$price_value            = trim( (string) ( $meta['price'] ?? '' ) );
?>
<div
	class="art-lms-payment-button-meta-box"
	data-access-scope="<?php echo esc_attr( $is_per_material_access ? Art_LMS_Payment_Buttons::ACCESS_SCOPE_PER_MATERIAL : Art_LMS_Payment_Buttons::ACCESS_SCOPE_SHARED ); ?>"
	data-shared-access-days="<?php echo esc_attr( (string) absint( $access_days ) ); ?>"
>
	<p class="description">
		<?php esc_html_e( 'Заголовок записи выше — внутреннее название кнопки только для админки.', 'art-lms' ); ?>
	</p>

	<table class="form-table" role="presentation">
		<tbody>
			<tr>
				<th scope="row">
					<label for="art_lms_product_name"><?php esc_html_e( 'Название продукта', 'art-lms' ); ?></label>
				</th>
				<td>
					<input
						type="text"
						class="regular-text"
						id="art_lms_product_name"
						name="art_lms_product_name"
						value="<?php echo esc_attr( $meta['product_name'] ?? '' ); ?>"
					>
					<p
						class="art-lms-field-required-notice art-lms-product-name-required-notice is-required-notice-hidden"
						id="art_lms_product_name_required_notice"
						role="alert"
						hidden
					>
						<?php esc_html_e( 'Укажите название продукта.', 'art-lms' ); ?>
					</p>
					<p class="description"><?php esc_html_e( 'Показывается на странице сайта и на checkout.', 'art-lms' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="art_lms_compare_price"><?php esc_html_e( 'Зачёркнутая цена (₽)', 'art-lms' ); ?></label>
				</th>
				<td>
					<?php
					$compare_price_display = Art_LMS_Formatting::format_integer_input_value( $meta['compare_price'] ?? '' );
					?>
					<input
						type="text"
						class="regular-text art-lms-num-input"
						id="art_lms_compare_price"
						name="art_lms_compare_price"
						value="<?php echo esc_attr( $compare_price_display ); ?>"
						inputmode="numeric"
					>
					<p class="description"><?php esc_html_e( 'Необязательно. Старая цена «до скидки».', 'art-lms' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="art_lms_price"><?php esc_html_e( 'Цена (₽)', 'art-lms' ); ?></label>
				</th>
				<td>
					<?php
					$price_display = Art_LMS_Formatting::format_integer_input_value( $meta['price'] ?? '' );
					?>
					<input
						type="text"
						class="regular-text art-lms-num-input"
						id="art_lms_price"
						name="art_lms_price"
						value="<?php echo esc_attr( $price_display ); ?>"
						inputmode="numeric"
						autocomplete="off"
					>
					<p
						class="art-lms-field-required-notice art-lms-price-required-notice is-required-notice-hidden"
						id="art_lms_price_required_notice"
						role="alert"
						hidden
					>
						<?php esc_html_e( 'Укажите цену.', 'art-lms' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="art_lms_access_mode"><?php esc_html_e( 'Срок доступа', 'art-lms' ); ?></label>
				</th>
				<td>
					<select id="art_lms_access_mode" name="art_lms_access_mode" class="art-lms-access-mode">
						<?php foreach ( $button_access_presets as $preset ) : ?>
							<option value="<?php echo esc_attr( (string) $preset['value'] ); ?>" <?php selected( $access_mode, (string) $preset['value'] ); ?>>
								<?php echo esc_html( $preset['label'] ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<p class="description art-lms-access-mode-desc art-lms-access-mode-desc--shared"<?php echo $is_per_material_access ? ' hidden' : ''; ?>>
						<?php esc_html_e( 'Срок считается с момента оплаты для всех материалов этой кнопки.', 'art-lms' ); ?>
					</p>
					<p class="description art-lms-access-mode-desc art-lms-access-mode-desc--per-material"<?php echo $is_per_material_access ? '' : ' hidden'; ?>>
						<?php esc_html_e( 'У каждого материала в списке ниже — свой срок. Срок считается с момента оплаты.', 'art-lms' ); ?>
					</p>
					<p class="art-lms-access-days-custom-wrap"<?php echo 'custom' === $access_mode ? '' : ' hidden'; ?>>
						<label for="art_lms_access_days_custom"><?php esc_html_e( 'Количество дней', 'art-lms' ); ?></label>
						<input
							type="number"
							class="small-text"
							id="art_lms_access_days_custom"
							name="art_lms_access_days_custom"
							value="<?php echo esc_attr( 'custom' === $access_mode ? (string) $access_days : '30' ); ?>"
							min="1"
						>
					</p>
				</td>
			</tr>
		</tbody>
	</table>

	<h3><?php esc_html_e( 'Материалы', 'art-lms' ); ?></h3>
	<p class="description"><?php esc_html_e( 'Добавьте материалы, которые откроются покупателю после оплаты.', 'art-lms' ); ?></p>

	<?php if ( empty( $materials_catalog ) ) : ?>
		<p><?php esc_html_e( 'Сначала создайте материалы в разделе «Материалы».', 'art-lms' ); ?></p>
	<?php else : ?>
		<p
			class="art-lms-field-required-notice art-lms-material-picker__required-notice art-lms-materials-required-notice is-required-notice-hidden"
			id="art_lms_materials_required_notice"
			role="alert"
			hidden
		>
			<?php esc_html_e( 'Добавьте хотя бы один материал, прежде чем сохранять платёжную кнопку.', 'art-lms' ); ?>
		</p>
		<div
			class="art-lms-material-picker<?php echo $is_per_material_access ? ' is-per-material-access' : ''; ?>"
			data-empty-label="<?php echo esc_attr__( 'Материалы не добавлены.', 'art-lms' ); ?>"
		>
			<div class="art-lms-material-picker__controls">
				<select id="art_lms_material_picker_select" class="art-lms-material-picker__select">
					<option value=""><?php esc_html_e( '— Выберите материал —', 'art-lms' ); ?></option>
					<?php foreach ( $materials_catalog as $material_id => $material_title ) : ?>
						<?php if ( isset( $selected_materials[ $material_id ] ) ) : ?>
							<?php continue; ?>
						<?php endif; ?>
						<option value="<?php echo esc_attr( (string) $material_id ); ?>">
							<?php echo esc_html( $material_title ); ?>
						</option>
					<?php endforeach; ?>
				</select>
				<button type="button" class="button art-lms-material-picker__add">
					<?php esc_html_e( 'Добавить', 'art-lms' ); ?>
				</button>
			</div>

			<ul class="art-lms-material-picker__selected" id="art_lms_material_selected_list">
				<?php foreach ( $selected_materials as $material_id => $material_title ) : ?>
					<?php
					$item_days   = isset( $material_access_days[ $material_id ] )
						? absint( $material_access_days[ $material_id ] )
						: absint( $access_days );
					$item_resolved = Art_LMS_Admin_Payment_Button_Editor::resolve_access_mode_from_days( $item_days, $presets );
					$item_mode     = $item_resolved['mode'];
					$item_custom   = $item_resolved['custom'];
					?>
					<li class="art-lms-material-picker__item" data-material-id="<?php echo esc_attr( (string) $material_id ); ?>">
						<span class="art-lms-material-picker__title"><?php echo esc_html( $material_title ); ?></span>
						<span class="art-lms-material-picker__access">
							<label class="screen-reader-text" for="art_lms_material_access_mode_<?php echo esc_attr( (string) $material_id ); ?>">
								<?php esc_html_e( 'Срок доступа', 'art-lms' ); ?>
							</label>
							<select
								id="art_lms_material_access_mode_<?php echo esc_attr( (string) $material_id ); ?>"
								class="art-lms-material-access-mode"
								name="art_lms_material_access_mode[<?php echo esc_attr( (string) $material_id ); ?>]"
							>
								<?php foreach ( $presets as $preset ) : ?>
									<option value="<?php echo esc_attr( (string) $preset['value'] ); ?>" <?php selected( $item_mode, (string) $preset['value'] ); ?>>
										<?php echo esc_html( $preset['label'] ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<span class="art-lms-material-access-custom-wrap"<?php echo 'custom' === $item_mode ? '' : ' hidden'; ?>>
								<label class="screen-reader-text" for="art_lms_material_access_days_custom_<?php echo esc_attr( (string) $material_id ); ?>">
									<?php esc_html_e( 'Срок в днях', 'art-lms' ); ?>
								</label>
								<input
									type="number"
									class="small-text art-lms-material-access-days-custom"
									id="art_lms_material_access_days_custom_<?php echo esc_attr( (string) $material_id ); ?>"
									name="art_lms_material_access_days_custom[<?php echo esc_attr( (string) $material_id ); ?>]"
									value="<?php echo esc_attr( (string) $item_custom ); ?>"
									min="1"
									aria-describedby="art_lms_material_access_days_hint_<?php echo esc_attr( (string) $material_id ); ?>"
								>
								<span
									class="art-lms-material-access-days-suffix"
									id="art_lms_material_access_days_hint_<?php echo esc_attr( (string) $material_id ); ?>"
								><?php esc_html_e( 'дн.', 'art-lms' ); ?></span>
							</span>
						</span>
						<button type="button" class="button-link-delete art-lms-material-picker__remove">
							<?php esc_html_e( 'Удалить', 'art-lms' ); ?>
						</button>
						<input type="hidden" name="art_lms_material_ids[]" value="<?php echo esc_attr( (string) $material_id ); ?>">
					</li>
				<?php endforeach; ?>
			</ul>

			<script type="application/json" class="art-lms-material-catalog" id="art_lms_material_catalog">
				<?php
				echo wp_json_encode(
					$materials_catalog,
					JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
				);
				?>
			</script>
		</div>
	<?php endif; ?>

	<script type="application/json" id="art_lms_payment_button_initial_state">
		<?php
		$material_access_state = array();

		foreach ( $selected_material_ids as $state_material_id ) {
			$state_material_id = absint( $state_material_id );
			$state_days        = isset( $material_access_days[ $state_material_id ] )
				? absint( $material_access_days[ $state_material_id ] )
				: absint( $access_days );
			$state_resolved    = Art_LMS_Admin_Payment_Button_Editor::resolve_access_mode_from_days( $state_days, $presets );

			$material_access_state[ (string) $state_material_id ] = array(
				'mode'   => $state_resolved['mode'],
				'custom' => (string) $state_resolved['custom'],
				'days'   => $state_days,
			);
		}

		echo wp_json_encode(
			array(
				'title'                 => $post->post_title,
				'productName'           => $meta['product_name'] ?? '',
				'comparePrice'          => $meta['compare_price'] ?? '',
				'price'                 => $meta['price'] ?? '',
				'accessMode'            => $access_mode,
				'accessDaysCustom'      => 'custom' === $access_mode ? (string) $access_days : '30',
				'materialIds'           => array_values( array_map( 'absint', $selected_material_ids ) ),
				'materialAccess'        => $material_access_state,
				'enabled'               => ! empty( $meta['enabled'] ) ? '1' : '0',
			),
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
		);
		?>
	</script>
</div>
