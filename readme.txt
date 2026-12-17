=== Woo Ride Booking & Fare Calculator ===
Contributors: codex
Tags: woocommerce, booking, ride booking, airport transfer
Requires at least: 6.5
Tested up to: 6.8
Requires PHP: 8.1
Stable tag: 3.1.17
License: GPLv2 or later

Production-ready WooCommerce ride booking flow with Google Maps route quotes, vehicle filtering, booking persistence, availability checks, and admin management.

== Google Maps setup ==

Enable billing and these APIs in your Google Cloud project:
* Browser key: Maps JavaScript API and Places API (New). Restrict the key to your website HTTP referrers.
* Server key: Routes API, plus Places API (New) if service-area restrictions are enabled. Restrict the key to the public IP used by your server.

Enter the keys in Ride Booking Settings. The connection test checks the server Routes API only.
Test pickup and drop-off suggestions on the booking page to verify the browser key separately.
Select addresses from the suggestions, complete the trip details, and click Calculate Quote.
The map draws the route returned by the same Routes API request used for distance and fare calculation.

== Service Areas and Enquiries ==

In Ride Booking Settings > Service Areas, enable restrictions, select a state and either the entire state or a county, click Add Area, then save. Uncheck selected areas to remove them. The suggested coverage is New York City (five boroughs), Westchester County, New Jersey and Connecticut. Restrictions start disabled and apply globally to both endpoints. The county list uses the Census 2024 gazetteer; Google must return a matching county name for county-only coverage.

In Ride Services > Service Settings, enable Custom Enquiry Only to show the existing enquiry form instead of checkout for all vehicles. Leave Urgent Booking Service unchecked for ordinary schedules; the service's normal lead time still applies. Requests are saved under Ride Bookings and use the existing quote notification flow. Turning this setting off restores normal vehicle behavior, including any vehicle-specific custom quote setting.

== Booking Form Appearance ==

Go to Ride Booking Settings > Booking Form Appearance. VIP Dark is the default charcoal/champagne palette. Light uses cream/bronze. Choose Custom Colors to apply the individual color pickers and Save Changes. Presets do not overwrite your saved custom colors. Keep custom text and button colors readable against their backgrounds.

The palette is scoped to the booking form; website branding and Google map tiles are not changed. Typography reuses the site's --lx-serif / --lx-sans tokens when present, with serif/sans-serif fallbacks. No additional font downloads are required. Clear page/CDN caches after deploying an update or changing colors if an old form remains visible.

== Changelog ==

= 3.1.17 =
* Custom Enquiry Only services now show estimated fares by default without urgent booking. Uncheck Show Pricing for Custom Enquiries to hide them.
* Estimates appear on vehicle cards, review and the expandable summary; the enquiry form remains active and checkout stays disabled. Urgent services retain their separate pricing setting.

= 3.1.16 =
* Restyled all booking steps with charcoal panels, cream typography and champagne-gold accents matching 247 VIP Limo.
* Added VIP Dark, Light and Custom color schemes under Ride Booking Settings > Booking Form Appearance, with scoped color pickers for panels, cards, inputs, text, accents and errors.
* Improved responsive cards, keyboard focus, reduced-motion support and the map loading placeholder. Google map tiles retain their own styling.

= 3.1.15 =
* Added a per-service Custom Enquiry Only setting independent of urgent booking; normal lead time applies and checkout is blocked server-side.
* Expanded coverage selection to state/county dropdowns for all 50 states and DC, with an NYC shortcut.

= 3.1.14 =
* Added global Service Areas settings with New York City, New York State, Westchester County, New Jersey and Connecticut choices.
* Optional coverage restrictions verify both endpoints with Places API (New) before calculating fares, adding to cart or submitting urgent/custom quote requests.
* Coverage is disabled by default. Enable Places API (New) for the server key before enabling it; additional Place Details requests may incur Google charges.

= 3.1.13 =
* Added a conditional Show Pricing for Urgent Bookings service setting, disabled by default.
* Urgent fares can appear as estimates on vehicle cards, review and the expandable summary without enabling checkout.

= 3.1.12 =
* Added JSON export/import under Ride Bookings > Export / Import and WooCommerce > Ride Export / Import.
* Transfer services, bookings or both, including settings and notes. Existing records are skipped.
* Cross-site imports remap imported services and detach order, vehicle and image IDs.
* Files are limited to 5 MB / 2,000 records. WooCommerce products/orders, media files and main settings are not transferred.

= 3.1.11 =
* Migrated address search to PlaceAutocompleteElement and Places API (New).
* Replaced legacy Directions calls with the server Routes API polyline.
* Preserved United States address validation and cleared stale selections on address edits.
