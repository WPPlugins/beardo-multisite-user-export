<?php
/**
 * Spreadsheet writer.
 *
 * Streams a header row plus data rows to the browser as either UTF-8 CSV or
 * an Excel workbook (.xlsx). Shared by the user export and the history export
 * so both formats are produced by exactly one code path.
 *
 * The XLSX writer emits the minimal Office Open XML package by hand: one
 * sheet, inline strings, no shared-string table, so the plugin ships no
 * spreadsheet dependency. Every cell is written as text, so a value that
 * looks like a formula is stored as a string and never evaluated.
 *
 * @package Beardo_MUE
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Streams tabular data as CSV or Excel.
 */
class Beardo_MUE_Spreadsheet_Writer {

	/**
	 * Format key for CSV output.
	 */
	const FORMAT_CSV = 'csv';

	/**
	 * Format key for Excel output.
	 */
	const FORMAT_EXCEL = 'excel';

	/**
	 * MIME type for CSV downloads.
	 */
	const MIME_CSV = 'text/csv; charset=utf-8';

	/**
	 * MIME type for Excel workbook downloads.
	 */
	const MIME_EXCEL = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

	/**
	 * CSV field separator.
	 */
	const CSV_SEPARATOR = ',';

	/**
	 * CSV field enclosure.
	 */
	const CSV_ENCLOSURE = '"';

	/**
	 * CSV escape character: empty for RFC 4180 quote doubling.
	 */
	const CSV_ESCAPE = '';

	/**
	 * Every format this writer can produce.
	 *
	 * @return string[] Format keys.
	 */
	public static function get_formats() {
		return array( self::FORMAT_CSV, self::FORMAT_EXCEL );
	}

	/**
	 * Resolve the download file extension for a format.
	 *
	 * @param string $format Format key.
	 * @return string Extension without the dot.
	 */
	public static function get_extension( $format ) {
		return self::FORMAT_EXCEL === $format ? 'xlsx' : 'csv';
	}

	/**
	 * Whether this server can produce the given format.
	 *
	 * Excel needs the PHP zip extension; CSV always works.
	 *
	 * @param string $format Format key.
	 * @return bool
	 */
	public static function is_supported( $format ) {
		return self::FORMAT_EXCEL !== $format || class_exists( 'ZipArchive' );
	}

	/**
	 * Message shown when Excel output is requested but cannot be produced.
	 *
	 * @return string Translated message.
	 */
	public static function get_unsupported_message() {
		return __( 'Excel export needs the PHP zip extension on this server. Use CSV instead.', 'beardo-multisite-user-export' );
	}

	/**
	 * Stream the rows in the requested format and terminate the request.
	 *
	 * @param string $format     Format key (csv|excel); anything else falls back to CSV.
	 * @param string $filename   Download filename.
	 * @param array  $headers    Column labels.
	 * @param array  $rows       Rows of raw cell values (escaped here, per format).
	 * @param string $sheet_name Worksheet name (Excel only).
	 */
	public static function send( $format, $filename, $headers, $rows, $sheet_name = 'Sheet1' ) {
		if ( self::FORMAT_EXCEL === $format ) {
			self::send_excel( $filename, $headers, $rows, $sheet_name );
		} else {
			self::send_csv( $filename, $headers, $rows );
		}

		self::finish();
	}

	/**
	 * Write one CSV row with formula-injection escaping on every cell.
	 *
	 * @param resource $output Output stream.
	 * @param array    $row    Raw cell values.
	 */
	private static function write_csv_row( $output, $row ) {
		// RFC 4180: an empty escape character makes fputcsv() double every
		// quote. PHP's default backslash escape leaves a \" sequence undoubled,
		// which spreadsheet apps read as the end of the cell, so the rest of
		// the value would spill into new, unescaped cells.
		fputcsv(
			$output,
			array_map( array( 'Beardo_MUE_Security', 'escape_csv_injection' ), $row ),
			self::CSV_SEPARATOR,
			self::CSV_ENCLOSURE,
			self::CSV_ESCAPE
		);
	}

	/**
	 * Stream CSV with a UTF-8 BOM and formula-injection escaping on every cell.
	 *
	 * @param string $filename Download filename.
	 * @param array  $headers  Column labels.
	 * @param array  $rows     Rows of raw cell values.
	 */
	private static function send_csv( $filename, $headers, $rows ) {
		self::send_headers( self::MIME_CSV, $filename );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming to php://output, not the filesystem.
		$output = fopen( 'php://output', 'w' );

		// Add BOM for UTF-8.
		fprintf( $output, chr( 0xEF ) . chr( 0xBB ) . chr( 0xBF ) );

		self::write_csv_row( $output, $headers );

		foreach ( $rows as $row ) {
			self::write_csv_row( $output, $row );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closing php://output stream.
		fclose( $output );
	}

	/**
	 * Build the .xlsx package and stream it.
	 *
	 * Dies with a message before any headers are sent when the workbook
	 * cannot be built, so the user sees an explanation rather than an empty
	 * download.
	 *
	 * @param string $filename   Download filename.
	 * @param array  $headers    Column labels.
	 * @param array  $rows       Rows of raw cell values.
	 * @param string $sheet_name Worksheet name.
	 */
	private static function send_excel( $filename, $headers, $rows, $sheet_name ) {
		if ( ! self::is_supported( self::FORMAT_EXCEL ) ) {
			wp_die( esc_html( self::get_unsupported_message() ) );
		}

		$bytes = self::build_xlsx( $headers, $rows, $sheet_name );

		if ( false === $bytes ) {
			wp_die( esc_html__( 'Could not build the Excel workbook.', 'beardo-multisite-user-export' ) );
		}

		self::send_headers( self::MIME_EXCEL, $filename );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- raw zip bytes served with a download Content-Type, never rendered as HTML.
		echo $bytes;
	}

	/**
	 * Assemble the workbook in a scratch file and return its bytes.
	 *
	 * @param array  $headers    Column labels.
	 * @param array  $rows       Rows of raw cell values.
	 * @param string $sheet_name Worksheet name.
	 * @return string|false Zip bytes, or false when the package could not be written.
	 */
	private static function build_xlsx( $headers, $rows, $sheet_name ) {
		$path = tempnam( get_temp_dir(), 'beardo-mue-export' );
		$zip  = new ZipArchive();

		if ( false === $path || true !== $zip->open( $path, ZipArchive::OVERWRITE ) ) {
			self::discard_temp( $path );
			return false;
		}

		foreach ( self::get_xlsx_parts( $headers, $rows, $sheet_name ) as $name => $xml ) {
			$zip->addFromString( $name, $xml );
		}
		$zip->close();

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading back a temp file this process just wrote.
		$bytes = file_get_contents( $path );
		self::discard_temp( $path );

		return false === $bytes ? false : $bytes;
	}

	/**
	 * Remove the scratch file, if one was created.
	 *
	 * @param string|false $path Scratch file path.
	 */
	private static function discard_temp( $path ) {
		if ( false !== $path && '' !== $path ) {
			wp_delete_file( $path );
		}
	}

	/**
	 * The package parts of a minimal single-sheet workbook, keyed by zip path.
	 *
	 * @param array  $headers    Column labels.
	 * @param array  $rows       Rows of raw cell values.
	 * @param string $sheet_name Worksheet name.
	 * @return array<string,string>
	 */
	private static function get_xlsx_parts( $headers, $rows, $sheet_name ) {
		$ns_pkg = 'http://schemas.openxmlformats.org/package/2006';
		$ns_doc = 'http://schemas.openxmlformats.org/officeDocument/2006';
		$ns_sml = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
		$xml    = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
		$rels   = $xml . '<Relationships xmlns="' . $ns_pkg . '/relationships">';
		$ns_rel = $ns_doc . '/relationships';
		$sheet  = self::xml_text( self::sanitize_sheet_name( $sheet_name ) );

		return array(
			'[Content_Types].xml'        => $xml . '<Types xmlns="' . $ns_pkg . '/content-types">'
				. '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
				. '<Default Extension="xml" ContentType="application/xml"/>'
				. '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
				. '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
				. '</Types>',
			'_rels/.rels'                => $rels
				. '<Relationship Id="rId1" Type="' . $ns_rel . '/officeDocument" Target="xl/workbook.xml"/>'
				. '</Relationships>',
			'xl/workbook.xml'            => $xml . '<workbook xmlns="' . $ns_sml . '" xmlns:r="' . $ns_rel . '">'
				. '<sheets><sheet name="' . $sheet . '" sheetId="1" r:id="rId1"/></sheets>'
				. '</workbook>',
			'xl/_rels/workbook.xml.rels' => $rels
				. '<Relationship Id="rId1" Type="' . $ns_rel . '/worksheet" Target="worksheets/sheet1.xml"/>'
				. '</Relationships>',
			'xl/worksheets/sheet1.xml'   => $xml . '<worksheet xmlns="' . $ns_sml . '">'
				. '<sheetData>' . self::get_sheet_rows( $headers, $rows ) . '</sheetData>'
				. '</worksheet>',
		);
	}

	/**
	 * Header row plus one <row> per data row, every cell an inline string.
	 *
	 * @param array $headers Column labels.
	 * @param array $rows    Rows of raw cell values.
	 * @return string
	 */
	private static function get_sheet_rows( $headers, $rows ) {
		$xml_rows = array( self::get_sheet_row( 1, $headers ) );

		foreach ( array_values( $rows ) as $index => $row ) {
			$xml_rows[] = self::get_sheet_row( $index + 2, $row );
		}

		return implode( '', $xml_rows );
	}

	/**
	 * One SpreadsheetML row of inline-string cells.
	 *
	 * @param int   $number 1-based row number.
	 * @param array $values Raw cell values.
	 * @return string
	 */
	private static function get_sheet_row( $number, $values ) {
		$cells = '';

		foreach ( $values as $value ) {
			$cells .= '<c t="inlineStr"><is><t xml:space="preserve">' . self::xml_text( $value ) . '</t></is></c>';
		}

		return '<row r="' . (int) $number . '">' . $cells . '</row>';
	}

	/**
	 * Escape a value for XML text content, dropping control characters XML 1.0
	 * cannot carry.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private static function xml_text( $value ) {
		$value = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $value );

		return htmlspecialchars( $value, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Constrain a worksheet name to what Excel accepts (1-31 chars, no []:*?/\).
	 *
	 * @param string $sheet_name Requested name.
	 * @return string Safe name.
	 */
	private static function sanitize_sheet_name( $sheet_name ) {
		$sheet_name = (string) preg_replace( '/[\[\]:*?\/\\\\]/', '', (string) $sheet_name );
		$sheet_name = substr( $sheet_name, 0, 31 );

		return '' === $sheet_name ? 'Sheet1' : $sheet_name;
	}

	/**
	 * Send download headers unless running under the test harness.
	 *
	 * @param string $content_type Content-Type header value.
	 * @param string $filename     Download filename.
	 */
	private static function send_headers( $content_type, $filename ) {
		if ( self::is_test_mode() ) {
			return;
		}

		header( 'Content-Type: ' . $content_type );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );
	}

	/**
	 * End the request after streaming, unless running under the test harness.
	 */
	private static function finish() {
		if ( self::is_test_mode() ) {
			return;
		}

		exit;
	}

	/**
	 * Whether the PHPUnit harness is driving this request.
	 *
	 * @return bool
	 */
	private static function is_test_mode() {
		return defined( 'BEARDO_MUE_TEST_MODE' ) && BEARDO_MUE_TEST_MODE;
	}
}
