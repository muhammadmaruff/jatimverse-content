<?php
/**
 * Plugin Name:       Jatimverse Traktir Kopi
 * Description:       Tombol "Traktir Kopi" di artikel untuk mendukung redaksi lewat QRIS.
 * Version:           1.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Jatimverse.ID
 * License:           GPL-2.0-or-later
 * Text Domain:       jatimverse-traktir-kopi
 * Update URI:        false
 *
 * @package Jatimverse_Traktir_Kopi
 */

defined( 'ABSPATH' ) || exit;

define( 'JVTK_VERSION', '1.1.0' );
define( 'JVTK_OPTION', 'jvtk_options' );

register_uninstall_hook( __FILE__, 'jvtk_uninstall' );

/**
 * Hapus pengaturan saat plugin dihapus. Gambar QRIS di Pustaka Media dibiarkan.
 */
function jvtk_uninstall() {
	delete_option( JVTK_OPTION );
}

/**
 * Nilai bawaan pengaturan.
 *
 * @return array
 */
function jvtk_defaults() {
	return array(
		'mode'     => 'admin',
		'qris_id'  => 0,
		'penerima' => 'Redaksi Jatimverse.ID',
		'label'    => 'Traktir Kopi',
		'ajakan'   => 'Suka dengan artikel ini? Traktir redaksi secangkir kopi agar kami terus mengabarkan Jawa Timur.',
		'catatan'  => 'Dukungan bersifat sukarela dan tidak memengaruhi isi pemberitaan.',
	);
}

/**
 * Pengaturan tersimpan, dilengkapi nilai bawaan.
 *
 * @return array
 */
function jvtk_options() {
	$opsi = get_option( JVTK_OPTION, array() );
	return wp_parse_args( is_array( $opsi ) ? $opsi : array(), jvtk_defaults() );
}

/**
 * Data gambar QRIS ukuran asli.
 *
 * @return array|false array( url, lebar, tinggi ) atau false bila belum ada.
 */
function jvtk_qris() {
	$opsi = jvtk_options();
	$id   = absint( $opsi['qris_id'] );
	return $id && wp_attachment_is_image( $id ) ? wp_get_attachment_image_src( $id, 'full' ) : false;
}

/**
 * Apakah fitur tampil untuk pengunjung pada halaman ini.
 *
 * @return bool
 */
function jvtk_aktif() {
	if ( is_admin() || ! is_singular( 'post' ) || is_preview() || post_password_required() ) {
		return false;
	}
	$opsi = jvtk_options();
	if ( 'publik' !== $opsi['mode'] && ! ( 'admin' === $opsi['mode'] && current_user_can( 'manage_options' ) ) ) {
		return false;
	}
	return (bool) jvtk_qris();
}

/* ---------- Tampilan artikel ---------- */

add_action( 'wp_enqueue_scripts', 'jvtk_enqueue' );
/**
 * Muat CSS/JS hanya di artikel yang menampilkan tombol.
 */
function jvtk_enqueue() {
	if ( ! jvtk_aktif() ) {
		return;
	}
	wp_enqueue_style( 'jvtk', plugins_url( 'assets/style.css', __FILE__ ), array(), JVTK_VERSION );
	wp_enqueue_script( 'jvtk', plugins_url( 'assets/script.js', __FILE__ ), array(), JVTK_VERSION, true );
}

/**
 * Tombol pembuka. Tanpa JavaScript, tautan membuka gambar QRIS langsung.
 *
 * @param string $kelas Kelas CSS tambahan.
 * @return string
 */
function jvtk_tombol( $kelas ) {
	$opsi = jvtk_options();
	$qris = jvtk_qris();
	return sprintf(
		'<a class="jvtk-btn %1$s" href="%2$s" data-jvtk-open rel="nofollow"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M4 8h13v6a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5zM17 9h1.500a2.500 2.500 0 0 1 0 5H17M8 2v3M12 2v3"></path></svg><span>%3$s</span></a>',
		esc_attr( $kelas ),
		esc_url( $qris[0] ),
		esc_html( $opsi['label'] )
	);
}

add_filter( 'the_content', 'jvtk_kotak', 99 );
/**
 * Kotak ajakan di akhir isi artikel.
 *
 * @param string $content Isi artikel.
 * @return string
 */
function jvtk_kotak( $content ) {
	// Lewati saat ringkasan (dek) dibuat dari isi artikel.
	if ( doing_filter( 'get_the_excerpt' ) || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}
	if ( get_the_ID() !== get_queried_object_id() || ! jvtk_aktif() ) {
		return $content;
	}
	$opsi = jvtk_options();
	return $content . '<aside class="jvtk-box" aria-label="' . esc_attr( $opsi['label'] ) . '"><span class="jvtk-box__teks">'
		. esc_html( $opsi['ajakan'] ) . '</span>' . jvtk_tombol( 'jvtk-btn--box' ) . '</aside>';
}

add_action( 'wp_footer', 'jvtk_dialog', 5 );
/**
 * Jendela QRIS, serta templat tombol yang dipasang JS ke baris penulis.
 */
function jvtk_dialog() {
	if ( ! jvtk_aktif() ) {
		return;
	}
	$opsi = jvtk_options();
	$qris = jvtk_qris();
	?>
	<template id="jvtk-tpl"><?php echo jvtk_tombol( 'jvtk-btn--meta' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sudah di-escape. ?></template>
	<dialog id="jvtk-dialog" class="jvtk-dialog" aria-labelledby="jvtk-judul">
		<button type="button" class="jvtk-dialog__tutup" data-jvtk-close aria-label="Tutup">&times;</button>
		<h2 id="jvtk-judul" class="jvtk-dialog__judul"><?php echo esc_html( $opsi['label'] ); ?></h2>
		<p>Pindai QRIS dengan aplikasi bank atau dompet digital, lalu isi nominal sesuai keinginan.</p>
		<img class="jvtk-dialog__qris" src="<?php echo esc_url( $qris[0] ); ?>" width="<?php echo esc_attr( $qris[1] ); ?>" height="<?php echo esc_attr( $qris[2] ); ?>" alt="<?php echo esc_attr( 'Kode QRIS ' . $opsi['penerima'] ); ?>" loading="lazy" decoding="async">
		<p class="jvtk-dialog__penerima">Penerima: <strong><?php echo esc_html( $opsi['penerima'] ); ?></strong><br>Pastikan nama di aplikasi Anda sesuai sebelum membayar.</p>
		<a class="jvtk-btn" href="<?php echo esc_url( $qris[0] ); ?>" download>Unduh QRIS</a>
		<p class="jvtk-dialog__catatan">Membaca lewat ponsel? Unduh QRIS, lalu pilih gambarnya dari galeri di menu pindai aplikasi Anda.</p>
		<?php if ( '' !== $opsi['catatan'] ) : ?>
			<p class="jvtk-dialog__catatan"><?php echo esc_html( $opsi['catatan'] ); ?></p>
		<?php endif; ?>
	</dialog>
	<?php
}

/* ---------- Pengaturan admin ---------- */

add_action( 'init', 'jvtk_register' );
/**
 * Daftarkan pengaturan. Akses ditangani options.php (nonce, manage_options)
 * dan REST /wp/v2/settings (manage_options), yang dipakai skrip pemasang.
 */
function jvtk_register() {
	register_setting(
		'jvtk',
		JVTK_OPTION,
		array(
			'type'              => 'object',
			'sanitize_callback' => 'jvtk_sanitize',
			'show_in_rest'      => array(
				'schema' => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'mode'     => array(
							'type' => 'string',
							'enum' => array( 'mati', 'admin', 'publik' ),
						),
						'qris_id'  => array( 'type' => 'integer' ),
						'penerima' => array( 'type' => 'string' ),
						'label'    => array( 'type' => 'string' ),
						'ajakan'   => array( 'type' => 'string' ),
						'catatan'  => array( 'type' => 'string' ),
					),
				),
			),
		)
	);
}

/**
 * Bersihkan masukan pengaturan.
 *
 * @param mixed $input Masukan formulir.
 * @return array
 */
function jvtk_sanitize( $input ) {
	$input = is_array( $input ) ? $input : array();
	$bawah = jvtk_defaults();
	$hasil = array();

	$mode          = isset( $input['mode'] ) ? $input['mode'] : '';
	$hasil['mode'] = in_array( $mode, array( 'mati', 'admin', 'publik' ), true ) ? $mode : 'admin';

	$id               = isset( $input['qris_id'] ) ? absint( $input['qris_id'] ) : 0;
	$hasil['qris_id'] = $id && wp_attachment_is_image( $id ) ? $id : 0;

	foreach ( array( 'penerima', 'label', 'ajakan', 'catatan' ) as $kunci ) {
		$nilai = isset( $input[ $kunci ] ) && is_string( $input[ $kunci ] ) ? sanitize_text_field( $input[ $kunci ] ) : '';
		// Hanya catatan yang boleh dikosongkan.
		$hasil[ $kunci ] = ( '' === $nilai && 'catatan' !== $kunci ) ? $bawah[ $kunci ] : $nilai;
	}
	return $hasil;
}

add_action( 'admin_menu', 'jvtk_menu' );
/**
 * Halaman Pengaturan > Traktir Kopi.
 */
function jvtk_menu() {
	$hook = add_options_page( 'Traktir Kopi', 'Traktir Kopi', 'manage_options', 'jvtk', 'jvtk_halaman' );
	add_action( 'admin_print_scripts-' . $hook, 'jvtk_admin_assets' );
}

/**
 * Pemilih gambar dari Pustaka Media.
 */
function jvtk_admin_assets() {
	wp_enqueue_media();
	wp_enqueue_script( 'jquery' );
	wp_add_inline_script(
		'jquery',
		"jQuery(function($){var f;$('#jvtk-pilih').on('click',function(){" .
		"if(!f){f=wp.media({title:'Pilih gambar QRIS',library:{type:'image'},multiple:false});" .
		"f.on('select',function(){var a=f.state().get('selection').first().toJSON();" .
		"$('#jvtk-qris').val(a.id);$('#jvtk-lihat').attr('src',a.url).show();});}f.open();});" .
		"$('#jvtk-hapus').on('click',function(){\$('#jvtk-qris').val(0);\$('#jvtk-lihat').hide();});});"
	);
}

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'jvtk_action_links' );
/**
 * Tautan Pengaturan di daftar plugin.
 *
 * @param array $links Tautan yang ada.
 * @return array
 */
function jvtk_action_links( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=jvtk' ) ) . '">Pengaturan</a>' );
	return $links;
}

/**
 * Isi halaman pengaturan.
 */
function jvtk_halaman() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$opsi = jvtk_options();
	$qris = jvtk_qris();
	$mode = array(
		'mati'   => 'Mati',
		'admin'  => 'Uji coba: hanya terlihat oleh admin yang masuk',
		'publik' => 'Publik: terlihat oleh semua pembaca',
	);
	$teks = array(
		'penerima' => array( 'Nama penerima', 'Samakan dengan nama merchant yang muncul saat QRIS dipindai.' ),
		'label'    => array( 'Teks tombol', '' ),
		'ajakan'   => array( 'Kalimat ajakan', 'Tampil di kotak pada akhir artikel.' ),
		'catatan'  => array( 'Catatan', 'Tampil di bawah QRIS. Boleh dikosongkan.' ),
	);
	?>
	<div class="wrap">
		<h1>Traktir Kopi</h1>
		<?php if ( ! $qris ) : ?>
			<div class="notice notice-warning inline"><p>Gambar QRIS belum dipilih, jadi tombol belum tampil di artikel.</p></div>
		<?php endif; ?>
		<form action="options.php" method="post">
			<?php settings_fields( 'jvtk' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">Status</th>
					<td><fieldset><legend class="screen-reader-text">Status</legend>
						<?php foreach ( $mode as $nilai => $label ) : ?>
							<label><input type="radio" name="<?php echo esc_attr( JVTK_OPTION ); ?>[mode]" value="<?php echo esc_attr( $nilai ); ?>" <?php checked( $opsi['mode'], $nilai ); ?>> <?php echo esc_html( $label ); ?></label><br>
						<?php endforeach; ?>
						<p class="description">Jika situs memakai cache halaman, kosongkan cache setelah mengubah status.</p>
					</fieldset></td>
				</tr>
				<tr>
					<th scope="row">Gambar QRIS</th>
					<td>
						<input type="hidden" id="jvtk-qris" name="<?php echo esc_attr( JVTK_OPTION ); ?>[qris_id]" value="<?php echo esc_attr( $opsi['qris_id'] ); ?>">
						<p><img id="jvtk-lihat" src="<?php echo esc_url( $qris ? $qris[0] : '' ); ?>" alt="Pratinjau QRIS" style="max-width:240px;height:auto;<?php echo $qris ? '' : 'display:none'; ?>"></p>
						<button type="button" class="button" id="jvtk-pilih">Pilih gambar</button>
						<button type="button" class="button-link-delete" id="jvtk-hapus">Lepas gambar</button>
					</td>
				</tr>
				<?php foreach ( $teks as $kunci => $isi ) : ?>
					<tr>
						<th scope="row"><label for="jvtk-<?php echo esc_attr( $kunci ); ?>"><?php echo esc_html( $isi[0] ); ?></label></th>
						<td>
							<input type="text" class="large-text" id="jvtk-<?php echo esc_attr( $kunci ); ?>" name="<?php echo esc_attr( JVTK_OPTION . '[' . $kunci . ']' ); ?>" value="<?php echo esc_attr( $opsi[ $kunci ] ); ?>">
							<?php if ( $isi[1] ) : ?>
								<p class="description"><?php echo esc_html( $isi[1] ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}
