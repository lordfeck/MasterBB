#!/usr/bin/env python3
"""Small write-contention check for the supported database providers."""

from __future__ import annotations

import argparse
import concurrent.futures
import re
import threading

from smoke import Browser, SmokeFailure, USER_NAME, USER_PASSWORD, login, require


def worker(browser: Browser, barrier: threading.Barrier, requests: int) -> None:
    barrier.wait(timeout=30)
    for _ in range(requests):
        page = browser.request("index.php")
        if "Smoke Board" not in page:
            summary = re.sub(r"\s+", " ", page)[:240]
            raise SmokeFailure(
                "concurrent board read/write housekeeping: "
                f"HTTP {browser.last_status}, response {summary!r}"
            )
        if browser.last_status != 200:
            raise SmokeFailure(f"concurrent request returned HTTP {browser.last_status}")
        for marker in ("Database operation failed", "Unable to query db", "Fatal error"):
            if marker in page:
                raise SmokeFailure(f"concurrent request exposed {marker!r}")
    browser.request("logout.php", {"logout": "Logout"})


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--base-url", required=True)
    parser.add_argument("--workers", type=int, default=6)
    parser.add_argument("--requests", type=int, default=4)
    args = parser.parse_args()
    barrier = threading.Barrier(args.workers)
    try:
        browsers = []
        for _ in range(args.workers):
            browser = Browser(args.base_url)
            page = login(browser, USER_NAME, USER_PASSWORD)
            require(page, f"Logged in as {USER_NAME}", "concurrency setup login")
            browsers.append(browser)
        with concurrent.futures.ThreadPoolExecutor(max_workers=args.workers) as pool:
            futures = [
                pool.submit(worker, browser, barrier, args.requests)
                for browser in browsers
            ]
            for future in futures:
                future.result(timeout=90)
    except Exception as error:
        print(f"not ok - concurrent database activity: {error}")
        return 1
    print(
        f"ok - concurrent database activity ({args.workers} clients, "
        f"{args.requests} board requests each)",
        flush=True,
    )
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
