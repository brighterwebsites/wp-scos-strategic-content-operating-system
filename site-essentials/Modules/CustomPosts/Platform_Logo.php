<?php
// v1.0 | 2026-12-16

/**
 * Platform Logo
 *
 * Renders a review-platform logo attachment as an <img> that always carries
 * width and height attributes.
 *
 * wp_get_attachment_image() takes the dimensions from attachment metadata. An
 * SVG has none, so the <img> came out without width/height and Lighthouse
 * flagged "Image elements do not have explicit width and height" (layout shift).
 * For SVG logos the dimensions are read from the file's root <svg> element.
 * Raster logos are left to core.
 *
 * The attributes only give the browser the aspect ratio: the displayed size is
 * still set in CSS by the element that renders the logo.
 *
 * @package    SiteEssentials
 * @subpackage Modules\CustomPosts
 */

namespace SiteEssentials\Modules\CustomPosts;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Platform_Logo {

    /**
     * Per-request cache of SVG dimensions, keyed by attachment ID.
     * A value is [ width, height ], or false when they could not be read.
     *
     * @var array<int, array{0:int,1:int}|false>
     */
    private static $dimensions = [];

    /**
     * Logo <img> markup, with width and height when they can be determined.
     *
     * @param int          $logo_id Attachment ID.
     * @param string|int[] $size    Image size, as for wp_get_attachment_image().
     * @param array        $attr    Attributes, as for wp_get_attachment_image().
     * @return string HTML, or '' when the attachment does not exist.
     */
    public static function image( int $logo_id, $size = 'full', array $attr = [] ): string {
        if ( ! isset( $attr['width'], $attr['height'] ) ) {
            $dimensions = self::svg_dimensions( $logo_id );
            if ( $dimensions ) {
                $attr['width']  = $dimensions[0];
                $attr['height'] = $dimensions[1];
            }
        }

        return wp_get_attachment_image( $logo_id, $size, false, $attr );
    }

    /**
     * Intrinsic width and height of an SVG attachment.
     *
     * @param int $logo_id Attachment ID.
     * @return array{0:int,1:int}|false [ width, height ], or false when the
     *                                  attachment is not an SVG or has no usable size.
     */
    public static function svg_dimensions( int $logo_id ) {
        if ( isset( self::$dimensions[ $logo_id ] ) ) {
            return self::$dimensions[ $logo_id ];
        }

        self::$dimensions[ $logo_id ] = false;

        if ( 'image/svg+xml' !== get_post_mime_type( $logo_id ) ) {
            return false;
        }

        $file = get_attached_file( $logo_id );
        if ( ! $file || ! is_readable( $file ) ) {
            return false;
        }

        // The root <svg> tag is at the top of the file: no need to read the paths.
        $head = file_get_contents( $file, false, null, 0, 8192 );
        if ( ! is_string( $head ) || ! preg_match( '/<svg\b[^>]*>/i', $head, $tag ) ) {
            return false;
        }

        self::$dimensions[ $logo_id ] = self::parse_svg_tag( $tag[0] );

        return self::$dimensions[ $logo_id ];
    }

    /**
     * Read the size from a root <svg ...> tag.
     *
     * width/height attributes win when both are plain or px numbers: that is the
     * intrinsic size. Otherwise (missing, %, em) the viewBox gives the ratio.
     *
     * @param string $tag The opening <svg> tag.
     * @return array{0:int,1:int}|false
     */
    private static function parse_svg_tag( string $tag ) {
        $width  = 0.0;
        $height = 0.0;

        // \s before the name keeps stroke-width and similar from matching.
        if (
            preg_match( '/\swidth\s*=\s*["\']\s*([0-9]*\.?[0-9]+)\s*(?:px)?\s*["\']/i', $tag, $w )
            && preg_match( '/\sheight\s*=\s*["\']\s*([0-9]*\.?[0-9]+)\s*(?:px)?\s*["\']/i', $tag, $h )
        ) {
            $width  = (float) $w[1];
            $height = (float) $h[1];
        }

        if ( $width <= 0 || $height <= 0 ) {
            $number = '[-+]?[0-9]*\.?[0-9]+';
            if ( preg_match(
                '/\sviewBox\s*=\s*["\']\s*' . $number . '[\s,]+' . $number . '[\s,]+(' . $number . ')[\s,]+(' . $number . ')\s*["\']/i',
                $tag,
                $box
            ) ) {
                $width  = (float) $box[1];
                $height = (float) $box[2];
            }
        }

        if ( $width <= 0 || $height <= 0 ) {
            return false;
        }

        return [ max( 1, (int) round( $width ) ), max( 1, (int) round( $height ) ) ];
    }
}
