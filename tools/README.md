# Dealer list tools

The plugin never ships dealer data. You fetch two public files and import them.

| File | Source | License | Needed |
| --- | --- | --- | --- |
| ATF "complete list of FFLs" (`MMYY-ffl-list.csv`) | ATF, Federal Firearms Listings page | U.S. government work | Monthly |
| Census ZCTA gazetteer (`20xx_Gaz_zcta_national.txt`) | U.S. Census Bureau, Gazetteer Files | U.S. government work (public domain) | Once a year |

The ZCTA file gives one centroid per ZIP code area. Dealers are placed at their ZIP centroid, which is accurate enough for a 10–100 mile radius search. It is fetched, not bundled, so each site uses the current vintage.

## First import

```bash
# 1. ZIP centroids (unzip the national ZCTA gazetteer from census.gov)
curl -LO https://www2.census.gov/geo/docs/maps-data/data/gazetteer/2024_Gazetteer/2024_Gaz_zcta_national.zip
unzip 2024_Gaz_zcta_national.zip

# 2. ATF list
xvfb-run -a python3 tools/fetch_atf_ffl.py ./ffl-data

# 3. Import
wp ffl-sot import --ffl=./ffl-data/latest-ffl-list.csv --zcta=./2024_Gaz_zcta_national.txt
wp ffl-sot status
```

You can also upload both files under **WooCommerce → FFL/SOT Checkout → Dealer list** if your upload limit allows it.

## Your own dealer list

If you only work with a few dealers, or cannot use the ATF file, import a CSV of your own. It needs a header row and these columns (any order; `street` and `phone` are optional):

```csv
license,name,street,city,state,zip,phone
9-00-001-01-6A-00001,Example Arms (DEMO),100 Sample St,Demoville,YY,00101,555-010-0001
```

Common header names such as `FFL Number`, `Dealer Name`, `ST` and `Zip Code` work too. The license must be the full 15-character FFL number; rows without it, a 2-letter state or a ZIP are skipped and counted, and duplicates are dropped.

```bash
wp ffl-sot import --ffl=my-dealers.csv --min-rows=1   # ZIP centroids must have been imported once
```

Or upload it on the **Dealer list** tab and tick *This is my own short list*. A short list replaces the whole dealer list.

## Monthly refresh

`refresh-ffl-list.sh` runs the fetcher and the import on the machine that hosts WordPress. See the cron line in the script. Safety rails:

- The fetcher validates size and header and writes atomically. A failed fetch leaves the previous file in place and exits non-zero.
- The importer loads into a staging table and swaps only when the new list has at least **Minimum rows** dealers (default 50,000), so a truncated file never replaces a good list.
- Only license types that can receive transfers (01, 02, 07, 08, 09, 10, 11) appear in search. SOT status is not on the ATF list; the plugin says so next to NFA dealer picks.

## Demo data

`tests/fixtures/0000-ffl-list.demo.csv` and `tests/fixtures/zcta.demo.txt` are fake files (fake names, fake states `YY`/`ZZ`) for local demos and tests:

```bash
wp ffl-sot import --ffl=tests/fixtures/0000-ffl-list.demo.csv --zcta=tests/fixtures/zcta.demo.txt --min-rows=1
```
