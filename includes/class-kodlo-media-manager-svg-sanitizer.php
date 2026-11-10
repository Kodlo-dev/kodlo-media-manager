<?php
/**
 * Kodlo Media Manager internal allowlist-based SVG sanitizer.
 *
 * Parses canonical SVG uploads, removes unsupported markup, and permits only
 * the local references and presentation values owned by the plugin policy.
 *
 * @package Kodlo_Media_Manager
 */

defined( 'ABSPATH' ) || exit;

class Kodlo_Media_Manager_SVG_Sanitizer {

	/** Maximum SVG payload parsed by the internal DOM sanitizer. */
	public const MAX_SVG_BYTES = 2097152;

	/** @var string[] */
	private array $allowed_tags = array(
		'svg', 'g', 'defs', 'symbol', 'use', 'title', 'desc',
		'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon',
		'text', 'tspan', 'textpath', 'clippath', 'mask', 'pattern', 'marker',
		'lineargradient', 'radialgradient', 'stop',
		'filter', 'fegaussianblur', 'feoffset', 'feblend', 'fecolormatrix',
		'fecomponenttransfer', 'fefunca', 'fefuncb', 'fefuncg', 'fefuncr',
		'fecomposite', 'feflood', 'femerge', 'femergenode', 'femorphology',
		'feturbulence', 'fedisplacementmap', 'fedropshadow', 'feimage', 'fetile',
	);

	/** @var string[] */
	private array $allowed_attributes = array(
		'id', 'class', 'role', 'aria-label', 'aria-labelledby', 'aria-describedby',
		'xmlns', 'xmlns:xlink', 'version', 'viewbox', 'preserveaspectratio',
		'x', 'y', 'x1', 'y1', 'x2', 'y2', 'cx', 'cy', 'r', 'rx', 'ry',
		'width', 'height', 'd', 'points', 'pathlength', 'transform',
		'fill', 'fill-opacity', 'fill-rule', 'stroke', 'stroke-width',
		'stroke-opacity', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit',
		'stroke-dasharray', 'stroke-dashoffset', 'opacity', 'color',
		'font-family', 'font-size', 'font-style', 'font-weight', 'text-anchor',
		'dominant-baseline', 'letter-spacing', 'word-spacing', 'direction',
		'display', 'visibility', 'overflow', 'clip-path', 'clip-rule', 'mask',
		'filter', 'marker-start', 'marker-mid', 'marker-end',
		'offset', 'stop-color', 'stop-opacity', 'gradientunits', 'gradienttransform',
		'spreadmethod', 'patternunits', 'patterncontentunits', 'patterntransform',
		'markerwidth', 'markerheight', 'markerunits', 'orient', 'refx', 'refy',
		'clippathunits', 'maskunits', 'maskcontentunits',
		'href', 'xlink:href', 'startoffset', 'method', 'spacing',
		'in', 'in2', 'result', 'stddeviation', 'dx', 'dy', 'mode', 'type',
		'values', 'tablevalues', 'slope', 'intercept', 'amplitude', 'exponent',
		'operator', 'k1', 'k2', 'k3', 'k4', 'flood-color', 'flood-opacity',
		'basefrequency', 'numoctaves', 'seed', 'stitchtiles', 'scale',
		'xchannelselector', 'ychannelselector', 'edgemode', 'radius',
	);

	/** @var string[] */
	private array $reference_attributes = array(
		'fill', 'stroke', 'color', 'stop-color', 'flood-color', 'clip-path', 'mask', 'filter',
		'marker-start', 'marker-mid', 'marker-end',
	);

	/**
	 * Sanitizes an SVG file in place.
	 */
	public function sanitize_file( string $file_path ): bool {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable
		if ( ! is_file( $file_path ) || ! is_writable( $file_path ) ) {
			return false;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_filesize -- This is the request-owned upload temporary file.
		$file_size = filesize( $file_path );
		if ( false === $file_size || 0 === $file_size || self::MAX_SVG_BYTES < $file_size ) {
			return false;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The upload temporary file must be read before WordPress stores it.
		$content = file_get_contents( $file_path );
		if ( false === $content || '' === trim( $content ) ) {
			return false;
		}

		$sanitized_content = $this->sanitize_content( $content );
		if ( '' === $sanitized_content ) {
			return false;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- The sanitized bytes replace only the request-owned upload temporary file.
		$written_bytes = file_put_contents( $file_path, $sanitized_content );
		return strlen( $sanitized_content ) === $written_bytes;
	}

	/**
	 * Sanitizes raw SVG XML.
	 */
	public function sanitize_content( string $svg_content ): string {
		if ( '' === trim( $svg_content )
			|| self::MAX_SVG_BYTES < strlen( $svg_content )
			|| ! class_exists( 'DOMDocument' )
			|| preg_match( '/<!\s*(?:DOCTYPE|ENTITY)\b/i', $svg_content ) ) {
			return '';
		}

		$previous = libxml_use_internal_errors( true );
		$dom      = new DOMDocument();
		$loaded   = $dom->loadXML( $svg_content, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		if ( ! $loaded || ! $dom->documentElement || 'svg' !== strtolower( $dom->documentElement->localName ) ) {
			return '';
		}

		$root_namespace = (string) $dom->documentElement->namespaceURI;
		if ( '' !== $root_namespace && 'http://www.w3.org/2000/svg' !== $root_namespace ) {
			return '';
		}

		if ( ! $this->sanitize_node( $dom->documentElement ) ) {
			return '';
		}

		$output = $dom->saveXML( $dom->documentElement );
		return false === $output ? '' : $output;
	}

	/**
	 * Sanitizes an element and its descendants.
	 */
	private function sanitize_node( DOMElement $element ): bool {
		$tag       = strtolower( $element->localName );
		$namespace = (string) $element->namespaceURI;

		if ( ! in_array( $tag, $this->allowed_tags, true )
			|| ( '' !== $namespace && 'http://www.w3.org/2000/svg' !== $namespace ) ) {
			if ( $element->parentNode ) {
				$element->parentNode->removeChild( $element );
			}
			return false;
		}

		$attributes = iterator_to_array( $element->attributes );
		foreach ( $attributes as $attribute ) {
			$name       = strtolower( $attribute->nodeName );
			$local_name = strtolower( $attribute->localName );
			$value      = trim( $attribute->nodeValue );

			if ( 0 === strpos( $local_name, 'on' )
				|| 'style' === $local_name
				|| preg_match( '/[\\\\\x00-\x1F\x7F]/', $value )
				|| ! in_array( $name, $this->allowed_attributes, true ) ) {
				$element->removeAttributeNode( $attribute );
				continue;
			}

			if ( in_array( $name, array( 'href', 'xlink:href' ), true ) && ! $this->is_internal_reference( $value ) ) {
				$element->removeAttributeNode( $attribute );
				continue;
			}

			if ( in_array( $name, $this->reference_attributes, true ) && ! $this->is_safe_paint_value( $value ) ) {
				$element->removeAttributeNode( $attribute );
				continue;
			}

			if ( preg_match( '/(?:javascript|vbscript|data|https?|ftp|file)\s*:/i', $value ) ) {
				$element->removeAttributeNode( $attribute );
			}
		}

		$children = iterator_to_array( $element->childNodes );
		foreach ( $children as $child ) {
			if ( $child instanceof DOMElement ) {
				$this->sanitize_node( $child );
			} elseif ( $child instanceof DOMProcessingInstruction ) {
				$element->removeChild( $child );
			}
		}

		return true;
	}

	private function is_internal_reference( string $value ): bool {
		return 1 === preg_match( '/^#[A-Za-z_][A-Za-z0-9_.:-]*$/', $value );
	}

	private function is_safe_paint_value( string $value ): bool {
		if ( preg_match( '/[\\\\\x00-\x1F\x7F<>;:\"\']/', $value ) ) {
			return false;
		}

		if ( false !== stripos( $value, 'url' ) ) {
			return 1 === preg_match( '/^url\(#[A-Za-z_][A-Za-z0-9_.:-]*\)$/i', $value );
		}

		return 1 === preg_match(
			'/^(?:#[0-9a-f]{3,8}|[a-z]+(?:-[a-z]+)*|(?:rgb|rgba|hsl|hsla)\([0-9.,%\s+\-\/]+\))$/i',
			$value
		);
	}
}
