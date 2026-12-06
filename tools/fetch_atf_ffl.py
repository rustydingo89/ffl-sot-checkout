#!/usr/bin/env python3
"""Fetch the newest ATF "complete list of FFLs" file. Fetcher only: no list data
is bundled with the plugin.

ATF's CDN often rejects plain curl and headless browsers, so this drives a real
Chrome window through Playwright. Run it under `xvfb-run` on a server.

    pip install playwright && playwright install chrome
    xvfb-run -a python3 tools/fetch_atf_ffl.py /var/lib/ffl-data

It tries this month and the two before, validates the download (size and the
LIC_REGN header), writes it atomically as MMYY-ffl-list.csv, and points
`latest-ffl-list.csv` at it. If every attempt fails, the last good file is left
untouched and the script exits non-zero, so a cron job never replaces a good
list with a bad one. Older lists are pruned, keeping the newest KEEP files.

Exit codes: 0 saved (prints the path), 2 listings page unreachable, 3 no valid file.
Adapted from Forge's earlier store-specific fetcher (see BUILT-WITH-GROK.md).
"""
import asyncio
import datetime
import os
import sys
from pathlib import Path

from playwright.async_api import async_playwright

OUT = Path(sys.argv[1] if len(sys.argv) > 1 else "./ffl-data")
PAGE = "https://www.atf.gov/firearms/tools-and-services-firearms-industry/federal-firearms-listings"
FILE_URL = "https://www.atf.gov/sites/default/files/ffl/{code}-ffl-list.csv"
MIN_BYTES = 5_000_000
KEEP = 3


def candidates():
    d = datetime.date.today().replace(day=1)
    for _ in range(3):
        yield f"{d:%m%y}"
        d = (d - datetime.timedelta(days=1)).replace(day=1)


def prune():
    files = sorted(OUT.glob("[0-9][0-9][0-9][0-9]-ffl-list.csv"), key=lambda p: p.stat().st_mtime, reverse=True)
    for old in files[KEEP:]:
        old.unlink(missing_ok=True)


async def main():
    OUT.mkdir(parents=True, exist_ok=True)
    async with async_playwright() as p:
        browser = await p.chromium.launch(channel="chrome", headless=False, args=["--disable-blink-features=AutomationControlled"])
        page = await (await browser.new_context()).new_page()
        resp = await page.goto(PAGE, wait_until="domcontentloaded", timeout=90_000)
        if not resp or resp.status != 200:
            print(f"ERROR listings page HTTP {resp.status if resp else '?'}; kept last good list", file=sys.stderr)
            await browser.close()
            sys.exit(2)
        for code in candidates():
            status, size, text = await page.evaluate(
                """async u => { const r = await fetch(u); const t = r.ok ? await r.text() : ''; return [r.status, t.length, t]; }""",
                FILE_URL.format(code=code),
            )
            if status == 200 and size > MIN_BYTES and text.lstrip("\ufeff").startswith("LIC_REGN"):
                final = OUT / f"{code}-ffl-list.csv"
                tmp = final.with_suffix(".csv.part")
                tmp.write_text(text)
                os.replace(tmp, final)
                latest = OUT / "latest-ffl-list.csv"
                latest.unlink(missing_ok=True)
                latest.symlink_to(final.name)
                prune()
                print(final)
                await browser.close()
                return
            print(f"{code}: HTTP {status}, {size} bytes", file=sys.stderr)
        await browser.close()
        print("ERROR no valid list found; kept last good list", file=sys.stderr)
        sys.exit(3)


asyncio.run(main())
