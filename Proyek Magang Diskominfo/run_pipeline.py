#!/usr/bin/env python
"""Run the Bantul Flood Intelligence stages in dependency order."""

from __future__ import annotations

import argparse
import os
import subprocess
import sys
from pathlib import Path


PROJECT_ROOT = Path(__file__).resolve().parent
STAGE_SCRIPTS = {
    1: "Tahap_1_Bantul_Flood_Intelligence_Data_Collection_Understanding.py",
    2: "Tahap_2_Bantul_Flood_Intelligence_Data_Validation_Standardisasi.py",
    3: "Tahap_3_Bantul_Flood_Intelligence_Data_Integration.py",
    4: "Tahap_4_Bantul_Flood_Intelligence_EDA.py",
    5: "Tahap_5_Bantul_Flood_Intelligence_Insight_&_Analytics.py",
    6: "Tahap_6_Bantul_Flood_Intelligence_Geospatial.py",
    7: "Tahap_7_Bantul_Flood_Intelligence_Dashboard.py",
}


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument(
        "--from-stage",
        type=int,
        choices=STAGE_SCRIPTS,
        default=1,
        help="Stage awal (default: 1; gunakan 2 untuk memakai data mentah yang ada).",
    )
    parser.add_argument(
        "--through-stage",
        type=int,
        choices=STAGE_SCRIPTS,
        default=7,
        help="Stage akhir yang dijalankan (default: 7).",
    )
    parser.add_argument(
        "--refresh-raw",
        action="store_true",
        help="Ambil ulang dan timpa file raw yang sudah ada pada Tahap 1.",
    )
    args = parser.parse_args()

    if args.from_stage > args.through_stage:
        parser.error("--from-stage harus lebih kecil atau sama dengan --through-stage.")

    environment = os.environ.copy()
    if args.refresh_raw:
        environment["BANTUL_REFRESH_RAW_DATA"] = "1"

    for stage_number in range(args.from_stage, args.through_stage + 1):
        script_path = PROJECT_ROOT / STAGE_SCRIPTS[stage_number]
        print(
            f"\n{'=' * 76}\nMenjalankan Tahap {stage_number}: {script_path.name}\n{'=' * 76}",
            flush=True,
        )
        subprocess.run(
            [sys.executable, str(script_path)],
            cwd=PROJECT_ROOT,
            env=environment,
            check=True,
        )

    print("\nPipeline selesai.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
