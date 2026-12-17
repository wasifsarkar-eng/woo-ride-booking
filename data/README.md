# County Selector Data

`us-counties-2024.json` is derived from the US Census Bureau 2024 national county gazetteer (public domain US government data). It contains county/county-equivalent names grouped by USPS state code for the 50 states and DC. Puerto Rico is excluded.

Source: https://www2.census.gov/geo/docs/maps-data/data/gazetteer/2024_Gazetteer/2024_Gaz_counties_national.zip

Only the USPS and NAME columns are retained. The dropdown is a reference list, not a boundary dataset. Booking validation matches Google's administrative-area components. If Google omits a county or uses a different name, county-only coverage fails closed. Entire-state selections do not require a county component. Connecticut uses Census planning regions; selecting the entire state avoids differences between Google's county names and this list.
