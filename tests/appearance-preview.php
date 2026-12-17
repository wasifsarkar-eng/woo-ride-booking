<?php
// CLI-only visual fixture using the real templates and stylesheet, without WordPress or Google.
if ( PHP_SAPI !== 'cli' ) exit;
define( 'ABSPATH', __DIR__ );
define( 'WRB_PATH', dirname( __DIR__ ) . '/' );
require WRB_PATH . 'includes/class-appearance.php';
require WRB_PATH . 'includes/class-settings.php';
require WRB_PATH . 'includes/class-service-areas.php';
require WRB_PATH . 'includes/class-services.php';
require WRB_PATH . 'includes/class-booking-form.php';
function __( $value, $domain = '' ) { return $value; }
function esc_attr( $value ) { return htmlspecialchars( $value, ENT_QUOTES ); }
function esc_html( $value ) { return esc_attr( $value ); }
function esc_url( $value ) { return esc_attr( $value ); }
function esc_html_e( $value, $domain = '' ) { echo esc_html( $value ); }
function esc_attr_e( $value, $domain = '' ) { echo esc_attr( $value ); }
function wp_nonce_field( ...$args ) {}
function home_url( $value ) { return '#'; }
function admin_url( $value ) { return '#'; }
function add_query_arg( ...$args ) { return ''; }
function get_option( $key, $fallback ) { global $argv; return array( 'color_scheme' => $argv[2] ?? 'vip_dark' ); }
function wp_parse_args( $value, $defaults ) { return array_merge( $defaults, $value ); }
$services = array();
$items = array( 'Airport Transfers' => 'Curbside pickups with flight tracking across BOS, JFK, LGA, EWR, PVD and more.', 'Corporate Travel' => 'Executive transport with billing accounts, NDAs, and discretion built in.', 'Long Distance Travel' => 'City-to-city luxury journeys throughout New England and NYC.', 'Private Black Car' => 'Hourly and as-directed service across the Northeast corridor.', 'School & Campus Visits' => 'Safe and reliable transportation for school tours and college visits.', 'Special Event' => 'Galas, premieres, and private occasions handled with elegance.', 'Urgent Booking' => 'Need transportation in under 12 hours? Request chauffeur availability.', 'Wedding Transportation' => 'Bride, groom and guest coordination with white-glove service.' );
foreach ( $items as $title => $description ) $services[] = array( 'id' => count( $services ) + 1, 'slug' => 'test', 'title' => $title, 'description' => $description, 'image' => '', 'meta' => array() );
$form = new WooRideBooking\Booking_Form( new WooRideBooking\Services(), new WooRideBooking\Settings() );
echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;background:#100f0e;padding:24px}';
echo file_get_contents( WRB_PATH . 'assets/css/frontend.css' );
echo '</style></head><body>';
$render = Closure::bind( function ( $services ) { $frontend_notice = array(); include WRB_PATH . 'templates/booking-form.php'; }, $form, WooRideBooking\Booking_Form::class );
$render( $services );
$step = max( 1, min( 4, (int) ( $argv[1] ?? 1 ) ) );
echo '<script>document.querySelectorAll("[data-step]").forEach(el=>el.classList.toggle("is-active",Number(el.dataset.step)===' . $step . '));';
echo 'document.querySelectorAll(".wrb-booking__progress span").forEach((el,i)=>el.classList.toggle("is-active",i<' . $step . '));';
if ( 4 === $step ) echo 'document.querySelector("[data-quote-request-panel]").hidden=false;document.querySelector("[data-review-title]").textContent="Send an Enquiry";document.querySelector("[data-add-booking]").hidden=true;';
echo 'document.body.dataset.overflow = String(document.documentElement.scrollWidth > innerWidth);</script></body></html>';
