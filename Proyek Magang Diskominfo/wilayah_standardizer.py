"""Modul Standardisasi dan Mapping Wilayah Administratif Kabupaten Bantul.

Bantul Flood Intelligence: Integrated Rainfall, Flood Risk & Vulnerable Settlement Analytics
Diskominfo Kabupaten Bantul

Modul ini mengimplementasikan:
1. Normalisasi nama Kalurahan (normalize_nama_kalurahan);
2. Normalisasi nama Kapanewon (normalize_nama_kapanewon);
3. Pelacakan hierarki: nama_asli → nama_normalisasi → nama_wilayah_standar;
4. Master referensi 75 Kalurahan dan 17 Kapanewon resmi Kabupaten Bantul;
5. Pemetaan terarah (Mapping):
   - API Kalurahan ↔ Master Kalurahan
   - API Kapanewon ↔ Master Kapanewon
6. Pencocokan berbasis exact, canonical space/hyphen, dan controlled fuzzy dengan threshold ketat;
7. Larangan pemaksaan relasi: unmatched tetap berstatus UNMATCHED;
8. Laporan audit: matched, unmatched, ambiguous, duplicate, normalization_changes.
"""

from __future__ import annotations

import difflib
import json
import logging
import os
import re
import sys
from dataclasses import asdict, dataclass
from pathlib import Path
from typing import Any, Dict, List, Optional, Set, Tuple

if hasattr(sys.stdout, "reconfigure"):
    sys.stdout.reconfigure(encoding="utf-8", errors="replace")

import pandas as pd

logger = logging.getLogger("WilayahStandardizer")
if not logger.handlers:
    handler = logging.StreamHandler()
    formatter = logging.Formatter(
        "[%(asctime)s] [%(levelname)s] [WilayahStandardizer] %(message)s",
        datefmt="%Y-%m-%d %H:%M:%S",
    )
    handler.setFormatter(formatter)
    logger.addHandler(handler)
    logger.setLevel(logging.INFO)

# ==============================================================================
# 1. MASTER DATA REFERENSI KABUPATEN BANTUL (75 KALURAHAN & 17 KAPANEWON)
# ==============================================================================

# 17 Kapanewon Resmi Kabupaten Bantul
MASTER_KAPANEWON = [
    {"kode_kec": "3402010", "kapanewon": "Srandakan"},
    {"kode_kec": "3402020", "kapanewon": "Sanden"},
    {"kode_kec": "3402030", "kapanewon": "Kretek"},
    {"kode_kec": "3402040", "kapanewon": "Pundong"},
    {"kode_kec": "3402050", "kapanewon": "Bambanglipuro"},
    {"kode_kec": "3402060", "kapanewon": "Pandak"},
    {"kode_kec": "3402070", "kapanewon": "Bantul"},
    {"kode_kec": "3402080", "kapanewon": "Imogiri"},
    {"kode_kec": "3402090", "kapanewon": "Dlingo"},
    {"kode_kec": "3402100", "kapanewon": "Pleret"},
    {"kode_kec": "3402110", "kapanewon": "Piyungan"},
    {"kode_kec": "3402120", "kapanewon": "Banguntapan"},
    {"kode_kec": "3402130", "kapanewon": "Sewon"},
    {"kode_kec": "3402140", "kapanewon": "Kasihan"},
    {"kode_kec": "3402150", "kapanewon": "Pajangan"},
    {"kode_kec": "3402160", "kapanewon": "Sedayu"},
    {"kode_kec": "3402170", "kapanewon": "Jetis"},
]

# 75 Kalurahan Resmi Kabupaten Bantul beserta Kapanewon Induk
MASTER_KALURAHAN = [
    # Sedayu
    {"kalurahan": "Argodadi", "kapanewon": "Sedayu", "kode_desa": "3402160001"},
    {"kalurahan": "Argorejo", "kapanewon": "Sedayu", "kode_desa": "3402160002"},
    {"kalurahan": "Argosari", "kapanewon": "Sedayu", "kode_desa": "3402160003"},
    {"kalurahan": "Argomulyo", "kapanewon": "Sedayu", "kode_desa": "3402160004"},
    # Kasihan
    {"kalurahan": "Bangunjiwo", "kapanewon": "Kasihan", "kode_desa": "3402140001"},
    {"kalurahan": "Tirtonirmolo", "kapanewon": "Kasihan", "kode_desa": "3402140002"},
    {"kalurahan": "Ngestiharjo", "kapanewon": "Kasihan", "kode_desa": "3402140003"},
    {"kalurahan": "Tamantirto", "kapanewon": "Kasihan", "kode_desa": "3402140004"},
    # Sewon
    {"kalurahan": "Pendowoharjo", "kapanewon": "Sewon", "kode_desa": "3402130001"},
    {"kalurahan": "Timbulharjo", "kapanewon": "Sewon", "kode_desa": "3402130002"},
    {"kalurahan": "Bangunharjo", "kapanewon": "Sewon", "kode_desa": "3402130003"},
    {"kalurahan": "Panggungharjo", "kapanewon": "Sewon", "kode_desa": "3402130004"},
    # Banguntapan
    {"kalurahan": "Tamanan", "kapanewon": "Banguntapan", "kode_desa": "3402120001"},
    {"kalurahan": "Jagalan", "kapanewon": "Banguntapan", "kode_desa": "3402120002"},
    {"kalurahan": "Singosaren", "kapanewon": "Banguntapan", "kode_desa": "3402120003"},
    {"kalurahan": "Wirokerten", "kapanewon": "Banguntapan", "kode_desa": "3402120004"},
    {"kalurahan": "Jambidan", "kapanewon": "Banguntapan", "kode_desa": "3402120005"},
    {"kalurahan": "Potorono", "kapanewon": "Banguntapan", "kode_desa": "3402120006"},
    {"kalurahan": "Baturetno", "kapanewon": "Banguntapan", "kode_desa": "3402120007"},
    {"kalurahan": "Banguntapan", "kapanewon": "Banguntapan", "kode_desa": "3402120008"},
    # Piyungan
    {"kalurahan": "Sitimulyo", "kapanewon": "Piyungan", "kode_desa": "3402110001"},
    {"kalurahan": "Srimulyo", "kapanewon": "Piyungan", "kode_desa": "3402110002"},
    {"kalurahan": "Srimartani", "kapanewon": "Piyungan", "kode_desa": "3402110003"},
    # Pleret
    {"kalurahan": "Wonolelo", "kapanewon": "Pleret", "kode_desa": "3402100001"},
    {"kalurahan": "Segoroyoso", "kapanewon": "Pleret", "kode_desa": "3402100002"},
    {"kalurahan": "Pleret", "kapanewon": "Pleret", "kode_desa": "3402100003"},
    {"kalurahan": "Bawuran", "kapanewon": "Pleret", "kode_desa": "3402100004"},
    {"kalurahan": "Wonokromo", "kapanewon": "Pleret", "kode_desa": "3402100005"},
    # Dlingo
    {"kalurahan": "Jatimulyo", "kapanewon": "Dlingo", "kode_desa": "3402090001"},
    {"kalurahan": "Terong", "kapanewon": "Dlingo", "kode_desa": "3402090002"},
    {"kalurahan": "Dlingo", "kapanewon": "Dlingo", "kode_desa": "3402090003"},
    {"kalurahan": "Muntuk", "kapanewon": "Dlingo", "kode_desa": "3402090004"},
    {"kalurahan": "Temuwuh", "kapanewon": "Dlingo", "kode_desa": "3402090005"},
    {"kalurahan": "Mangunan", "kapanewon": "Dlingo", "kode_desa": "3402090006"},
    # Imogiri
    {"kalurahan": "Girirejo", "kapanewon": "Imogiri", "kode_desa": "3402080001"},
    {"kalurahan": "Wukirsari", "kapanewon": "Imogiri", "kode_desa": "3402080002"},
    {"kalurahan": "Imogiri", "kapanewon": "Imogiri", "kode_desa": "3402080003"},
    {"kalurahan": "Karangtalun", "kapanewon": "Imogiri", "kode_desa": "3402080004"},
    {"kalurahan": "Karangtengah", "kapanewon": "Imogiri", "kode_desa": "3402080005"},
    {"kalurahan": "Sriharjo", "kapanewon": "Imogiri", "kode_desa": "3402080006"},
    {"kalurahan": "Kebonagung", "kapanewon": "Imogiri", "kode_desa": "3402080007"},
    {"kalurahan": "Selopamioro", "kapanewon": "Imogiri", "kode_desa": "3402080008"},
    # Jetis
    {"kalurahan": "Patalan", "kapanewon": "Jetis", "kode_desa": "3402170001"},
    {"kalurahan": "Sumberagung", "kapanewon": "Jetis", "kode_desa": "3402170002"},
    {"kalurahan": "Trimulyo", "kapanewon": "Jetis", "kode_desa": "3402170003"},
    {"kalurahan": "Canden", "kapanewon": "Jetis", "kode_desa": "3402170004"},
    # Bantul
    {"kalurahan": "Ringinharjo", "kapanewon": "Bantul", "kode_desa": "3402070001"},
    {"kalurahan": "Palbapang", "kapanewon": "Bantul", "kode_desa": "3402070002"},
    {"kalurahan": "Bantul", "kapanewon": "Bantul", "kode_desa": "3402070003"},
    {"kalurahan": "Trirenggo", "kapanewon": "Bantul", "kode_desa": "3402070004"},
    {"kalurahan": "Sabdodadi", "kapanewon": "Bantul", "kode_desa": "3402070005"},
    # Pajangan
    {"kalurahan": "Guwosari", "kapanewon": "Pajangan", "kode_desa": "3402150001"},
    {"kalurahan": "Sendangsari", "kapanewon": "Pajangan", "kode_desa": "3402150002"},
    {"kalurahan": "Triwidadi", "kapanewon": "Pajangan", "kode_desa": "3402150003"},
    # Pandak
    {"kalurahan": "Caturharjo", "kapanewon": "Pandak", "kode_desa": "3402060001"},
    {"kalurahan": "Triharjo", "kapanewon": "Pandak", "kode_desa": "3402060002"},
    {"kalurahan": "Gilangharjo", "kapanewon": "Pandak", "kode_desa": "3402060003"},
    {"kalurahan": "Wijirejo", "kapanewon": "Pandak", "kode_desa": "3402060004"},
    # Bambanglipuro
    {"kalurahan": "Sidomulyo", "kapanewon": "Bambanglipuro", "kode_desa": "3402050001"},
    {"kalurahan": "Mulyodadi", "kapanewon": "Bambanglipuro", "kode_desa": "3402050002"},
    {"kalurahan": "Sumbermulyo", "kapanewon": "Bambanglipuro", "kode_desa": "3402050003"},
    # Pundong
    {"kalurahan": "Seloharjo", "kapanewon": "Pundong", "kode_desa": "3402040001"},
    {"kalurahan": "Panjangrejo", "kapanewon": "Pundong", "kode_desa": "3402040002"},
    {"kalurahan": "Srihardono", "kapanewon": "Pundong", "kode_desa": "3402040003"},
    # Kretek
    {"kalurahan": "Donotirto", "kapanewon": "Kretek", "kode_desa": "3402030001"},
    {"kalurahan": "Parangtritis", "kapanewon": "Kretek", "kode_desa": "3402030002"},
    {"kalurahan": "Tirtohargo", "kapanewon": "Kretek", "kode_desa": "3402030003"},
    {"kalurahan": "Tirtosari", "kapanewon": "Kretek", "kode_desa": "3402030004"},
    {"kalurahan": "Tirtomulyo", "kapanewon": "Kretek", "kode_desa": "3402030005"},
    # Sanden
    {"kalurahan": "Gadingsari", "kapanewon": "Sanden", "kode_desa": "3402020001"},
    {"kalurahan": "Gadingharjo", "kapanewon": "Sanden", "kode_desa": "3402020002"},
    {"kalurahan": "Srigading", "kapanewon": "Sanden", "kode_desa": "3402020003"},
    {"kalurahan": "Murtigading", "kapanewon": "Sanden", "kode_desa": "3402020004"},
    # Srandakan
    {"kalurahan": "Poncosari", "kapanewon": "Srandakan", "kode_desa": "3402010001"},
    {"kalurahan": "Trimurti", "kapanewon": "Srandakan", "kode_desa": "3402010002"},
]


# ==============================================================================
# 2. FUNGSI NORMALISASI NAMA KALURAHAN & KAPANEWON
# ==============================================================================

def normalize_nama_kalurahan(nama: Optional[str]) -> str:
    """Normalisasi nama Kalurahan dengan aturan standar.

    Aturan:
    - Lowercase;
    - Trim whitespace awal/akhir;
    - Normalisasi spasi ganda menjadi spasi tunggal;
    - Menghapus prefix: 'kel.', 'kelurahan', 'kal.', 'kalurahan', 'desa', 'ds.';
    - Menangani tanda baca (titik, koma, kutip, dash);
    - Menghasilkan string bersih untuk pencocokan.
    """
    if nama is None:
        return ""
    s = str(nama).strip().lower()
    if not s:
        return ""

    # Normalisasi dash dan underscore
    s = s.replace("–", "-").replace("—", "-").replace("_", " ")

    # Hapus tanda baca umum
    s = re.sub(r"""['".,/#!$%\^&\*;:{}=`~()]""", " ", s)

    # Hapus prefix administratif Kalurahan/Desa
    prefix_pattern = r"^(kelurahan|kel|kalurahan|kal|desa|ds)\s+"
    s = re.sub(prefix_pattern, "", s)

    # Normalisasi spasi berlebih
    s = re.sub(r"\s+", " ", s).strip()
    return s


def normalize_nama_kapanewon(nama: Optional[str]) -> str:
    """Normalisasi nama Kapanewon dengan aturan standar.

    Aturan:
    - Lowercase;
    - Trim whitespace;
    - Normalisasi spasi ganda;
    - Menghapus prefix: 'kapanewon', 'kap.', 'kecamatan', 'kec.', 'kemantren';
    - Menangani tanda baca;
    - Menghasilkan string bersih untuk pencocokan.
    """
    if nama is None:
        return ""
    s = str(nama).strip().lower()
    if not s:
        return ""

    s = s.replace("–", "-").replace("—", "-").replace("_", " ")
    s = re.sub(r"""['".,/#!$%\^&\*;:{}=`~()]""", " ", s)

    # Hapus prefix administratif Kapanewon/Kecamatan
    prefix_pattern = r"^(kapanewon|kap|kecamatan|kec|kemantren|kem)\s+"
    s = re.sub(prefix_pattern, "", s)

    s = re.sub(r"\s+", " ", s).strip()
    return s


def get_canonical_key(normalized_name: str) -> str:
    """Menghasilkan kunci kanonikal murni tanpa spasi/dash untuk mendeteksi variasi kata majemuk Jawa.

    Contoh: 'karang tengah' vs 'karangtengah' -> 'karangtengah'
    """
    return re.sub(r"[\s-]", "", normalized_name.lower())


# ==============================================================================
# 3. KELAS AUDIT & HASIL MAPPING
# ==============================================================================

@dataclass
class MappingRecord:
    nama_asli: str
    nama_normalisasi: str
    nama_wilayah_standar: Optional[str]
    status: str  # MATCH, UNMATCHED, AMBIGUOUS
    score: float
    metode_match: str  # EXACT, CANONICAL_SPACE, FUZZY, NONE
    catatan: str
    kapanewon_induk: Optional[str] = None
    kode_wilayah: Optional[str] = None


@dataclass
class MappingReport:
    tingkat_wilayah: str  # KALURAHAN atau KAPANEWON
    total_input: int
    matched_count: int
    unmatched_count: int
    ambiguous_count: int
    duplicate_count: int
    normalization_changes_count: int
    records: List[MappingRecord]
    matched_list: List[str]
    unmatched_list: List[str]
    ambiguous_list: List[str]
    duplicate_list: List[str]
    normalization_changes_list: List[Dict[str, str]]

    def to_dataframe(self) -> pd.DataFrame:
        rows = [asdict(r) for r in self.records]
        return pd.DataFrame(rows)

    def print_summary(self) -> None:
        print("\n" + "=" * 80)
        print(f"LAPORAN AUDIT STANDARDISASI WILAYAH: {self.tingkat_wilayah}")
        print("=" * 80)
        print(f"Total Input                    : {self.total_input}")
        print(f"Matched                        : {self.matched_count} ({self.matched_count/self.total_input*100:.1f}%)")
        print(f"Unmatched                      : {self.unmatched_count}")
        print(f"Ambiguous                      : {self.ambiguous_count}")
        print(f"Duplicate                      : {self.duplicate_count}")
        print(f"Normalization Changes Detected : {self.normalization_changes_count}")
        print("-" * 80)
        print("CONTOH HASIL MAPPING (nama_asli → nama_wilayah_standar [STATUS]):")
        for r in self.records[:15]:
            std = r.nama_wilayah_standar if r.nama_wilayah_standar else "None"
            print(f"  {r.nama_asli:<30} → {std:<20} [{r.status}] ({r.metode_match}, score={r.score:.2f})")
        if len(self.records) > 15:
            print(f"  ... dan {len(self.records) - 15} entri lainnya.")

        if self.unmatched_list:
            print("\nDAFTAR UNMATCHED:")
            for u in self.unmatched_list:
                print(f"  ❌ {u}")

        if self.ambiguous_list:
            print("\nDAFTAR AMBIGUOUS:")
            for a in self.ambiguous_list:
                print(f"  ⚠️ {a}")
        print("=" * 80)


# ==============================================================================
# 4. ENGINE MAPPING TERKONTROL (CONTROLLED MAPPING ENGINE)
# ==============================================================================

class WilayahStandardizer:
    """Engine pengelola kamus master dan pencocokan nama wilayah."""

    def __init__(self) -> None:
        self.master_kalurahan_df = pd.DataFrame(MASTER_KALURAHAN)
        self.master_kapanewon_df = pd.DataFrame(MASTER_KAPANEWON)

        # Lookup maps untuk Kalurahan
        self.kal_exact_map: Dict[str, Dict[str, Any]] = {}
        self.kal_canonical_map: Dict[str, Dict[str, Any]] = {}

        for _, row in self.master_kalurahan_df.iterrows():
            norm = normalize_nama_kalurahan(row["kalurahan"])
            canon = get_canonical_key(norm)
            item = row.to_dict()
            self.kal_exact_map[norm] = item
            self.kal_canonical_map[canon] = item

        # Lookup maps untuk Kapanewon
        self.kap_exact_map: Dict[str, Dict[str, Any]] = {}
        self.kap_canonical_map: Dict[str, Dict[str, Any]] = {}

        for _, row in self.master_kapanewon_df.iterrows():
            norm = normalize_nama_kapanewon(row["kapanewon"])
            canon = get_canonical_key(norm)
            item = row.to_dict()
            self.kap_exact_map[norm] = item
            self.kap_canonical_map[canon] = item

    def map_single_kalurahan(
        self, nama_asli: str, threshold: float = 0.85
    ) -> MappingRecord:
        """Memetakan satu nama kalurahan ke master dengan threshold ketat."""
        norm = normalize_nama_kalurahan(nama_asli)
        canon = get_canonical_key(norm)

        if not norm:
            return MappingRecord(
                nama_asli=str(nama_asli),
                nama_normalisasi="",
                nama_wilayah_standar=None,
                status="UNMATCHED",
                score=0.0,
                metode_match="NONE",
                catatan="Nama input kosong atau tidak valid.",
            )

        # Tahap 1: Exact Normalized Match
        if norm in self.kal_exact_map:
            match_data = self.kal_exact_map[norm]
            return MappingRecord(
                nama_asli=nama_asli,
                nama_normalisasi=norm,
                nama_wilayah_standar=match_data["kalurahan"],
                status="MATCH",
                score=1.0,
                metode_match="EXACT",
                catatan="Pencocokan persis setelah normalisasi prefix dan tanda baca.",
                kapanewon_induk=match_data.get("kapanewon"),
                kode_wilayah=match_data.get("kode_desa"),
            )

        # Tahap 2: Canonical Match (variasi spasi / tanda hubung)
        if canon in self.kal_canonical_map:
            match_data = self.kal_canonical_map[canon]
            return MappingRecord(
                nama_asli=nama_asli,
                nama_normalisasi=norm,
                nama_wilayah_standar=match_data["kalurahan"],
                status="MATCH",
                score=0.98,
                metode_match="CANONICAL_SPACE",
                catatan=f"Cocok via kanonikal spasi ('{norm}' vs '{match_data['kalurahan']}').",
                kapanewon_induk=match_data.get("kapanewon"),
                kode_wilayah=match_data.get("kode_desa"),
            )

        # Tahap 3: Controlled Fuzzy Match
        candidates = []
        for master_norm, master_data in self.kal_exact_map.items():
            sim = difflib.SequenceMatcher(None, norm, master_norm).ratio()
            candidates.append((sim, master_data))

        candidates.sort(key=lambda x: x[0], reverse=True)
        best_sim, best_data = candidates[0]
        second_sim = candidates[1][0] if len(candidates) > 1 else 0.0

        if best_sim >= threshold:
            # Periksa ambiguitas (jika kandidat kedua memiliki kemiripan sangat dekat)
            if (best_sim - second_sim) < 0.05 and second_sim >= threshold:
                return MappingRecord(
                    nama_asli=nama_asli,
                    nama_normalisasi=norm,
                    nama_wilayah_standar=None,
                    status="AMBIGUOUS",
                    score=best_sim,
                    metode_match="FUZZY_AMBIGUOUS",
                    catatan=f"Ambiguitas tinggi antara '{best_data['kalurahan']}' ({best_sim:.2f}) dan '{candidates[1][1]['kalurahan']}' ({second_sim:.2f}). Tidak dipaksakan.",
                )

            return MappingRecord(
                nama_asli=nama_asli,
                nama_normalisasi=norm,
                nama_wilayah_standar=best_data["kalurahan"],
                status="MATCH",
                score=round(best_sim, 3),
                metode_match="FUZZY_VALIDATED",
                catatan=f"Fuzzy match valid di atas threshold {threshold} ({best_sim*100:.1f}%).",
                kapanewon_induk=best_data.get("kapanewon"),
                kode_wilayah=best_data.get("kode_desa"),
            )

        # Jika di bawah threshold -> Wajib UNMATCHED (Tidak boleh memaksa match)
        return MappingRecord(
            nama_asli=nama_asli,
            nama_normalisasi=norm,
            nama_wilayah_standar=None,
            status="UNMATCHED",
            score=round(best_sim, 3),
            metode_match="NONE",
            catatan=f"Tidak ditemukan kecocokan (kemiripan tertinggi '{best_data['kalurahan']}' hanya {best_sim*100:.1f}% < threshold {threshold*100:.0f}%).",
        )

    def map_single_kapanewon(
        self, nama_asli: str, threshold: float = 0.85
    ) -> MappingRecord:
        """Memetakan satu nama kapanewon ke master dengan threshold ketat."""
        norm = normalize_nama_kapanewon(nama_asli)
        canon = get_canonical_key(norm)

        if not norm:
            return MappingRecord(
                nama_asli=str(nama_asli),
                nama_normalisasi="",
                nama_wilayah_standar=None,
                status="UNMATCHED",
                score=0.0,
                metode_match="NONE",
                catatan="Nama input kosong atau tidak valid.",
            )

        if norm in self.kap_exact_map:
            match_data = self.kap_exact_map[norm]
            return MappingRecord(
                nama_asli=nama_asli,
                nama_normalisasi=norm,
                nama_wilayah_standar=match_data["kapanewon"],
                status="MATCH",
                score=1.0,
                metode_match="EXACT",
                catatan="Pencocokan persis setelah normalisasi prefix dan tanda baca.",
                kode_wilayah=match_data.get("kode_kec"),
            )

        if canon in self.kap_canonical_map:
            match_data = self.kap_canonical_map[canon]
            return MappingRecord(
                nama_asli=nama_asli,
                nama_normalisasi=norm,
                nama_wilayah_standar=match_data["kapanewon"],
                status="MATCH",
                score=0.98,
                metode_match="CANONICAL_SPACE",
                catatan="Cocok via kanonikal spasi.",
                kode_wilayah=match_data.get("kode_kec"),
            )

        candidates = []
        for master_norm, master_data in self.kap_exact_map.items():
            sim = difflib.SequenceMatcher(None, norm, master_norm).ratio()
            candidates.append((sim, master_data))

        candidates.sort(key=lambda x: x[0], reverse=True)
        best_sim, best_data = candidates[0]
        second_sim = candidates[1][0] if len(candidates) > 1 else 0.0

        if best_sim >= threshold:
            if (best_sim - second_sim) < 0.05 and second_sim >= threshold:
                return MappingRecord(
                    nama_asli=nama_asli,
                    nama_normalisasi=norm,
                    nama_wilayah_standar=None,
                    status="AMBIGUOUS",
                    score=best_sim,
                    metode_match="FUZZY_AMBIGUOUS",
                    catatan="Ambiguitas tinggi antara 2 kapanewon kandidat.",
                )

            return MappingRecord(
                nama_asli=nama_asli,
                nama_normalisasi=norm,
                nama_wilayah_standar=best_data["kapanewon"],
                status="MATCH",
                score=round(best_sim, 3),
                metode_match="FUZZY_VALIDATED",
                catatan=f"Fuzzy match valid di atas threshold {threshold} ({best_sim*100:.1f}%).",
                kode_wilayah=best_data.get("kode_kec"),
            )

        return MappingRecord(
            nama_asli=nama_asli,
            nama_normalisasi=norm,
            nama_wilayah_standar=None,
            status="UNMATCHED",
            score=round(best_sim, 3),
            metode_match="NONE",
            catatan=f"Tidak ditemukan kecocokan (skor tertinggi {best_sim*100:.1f}%).",
        )

    def map_kalurahan_list(
        self, input_list: List[str], threshold: float = 0.85
    ) -> MappingReport:
        """Memproses daftar nama kalurahan dan menghasilkan laporan komprehensif."""
        records: List[MappingRecord] = []
        matched_list: List[str] = []
        unmatched_list: List[str] = []
        ambiguous_list: List[str] = []
        norm_changes: List[Dict[str, str]] = []

        seen_inputs: Set[str] = set()
        duplicate_list: List[str] = []

        for item in input_list:
            if item in seen_inputs:
                duplicate_list.append(str(item))
            seen_inputs.add(str(item))

            rec = self.map_single_kalurahan(item, threshold=threshold)
            records.append(rec)

            if rec.status == "MATCH":
                matched_list.append(f"{rec.nama_asli} → MATCH")
            elif rec.status == "AMBIGUOUS":
                ambiguous_list.append(f"{rec.nama_asli} → AMBIGUOUS")
            else:
                unmatched_list.append(f"{rec.nama_asli} → UNMATCHED")

            # Deteksi perubahan normalisasi
            if str(item).lower().strip() != rec.nama_normalisasi:
                norm_changes.append(
                    {
                        "nama_asli": str(item),
                        "nama_normalisasi": rec.nama_normalisasi,
                        "nama_standar": rec.nama_wilayah_standar or "-",
                    }
                )

        return MappingReport(
            tingkat_wilayah="KALURAHAN",
            total_input=len(input_list),
            matched_count=len(matched_list),
            unmatched_count=len(unmatched_list),
            ambiguous_count=len(ambiguous_list),
            duplicate_count=len(duplicate_list),
            normalization_changes_count=len(norm_changes),
            records=records,
            matched_list=matched_list,
            unmatched_list=unmatched_list,
            ambiguous_list=ambiguous_list,
            duplicate_list=duplicate_list,
            normalization_changes_list=norm_changes,
        )

    def map_kapanewon_list(
        self, input_list: List[str], threshold: float = 0.85
    ) -> MappingReport:
        """Memproses daftar nama kapanewon dan menghasilkan laporan komprehensif."""
        records: List[MappingRecord] = []
        matched_list: List[str] = []
        unmatched_list: List[str] = []
        ambiguous_list: List[str] = []
        norm_changes: List[Dict[str, str]] = []

        seen_inputs: Set[str] = set()
        duplicate_list: List[str] = []

        for item in input_list:
            if item in seen_inputs:
                duplicate_list.append(str(item))
            seen_inputs.add(str(item))

            rec = self.map_single_kapanewon(item, threshold=threshold)
            records.append(rec)

            if rec.status == "MATCH":
                matched_list.append(f"{rec.nama_asli} → MATCH")
            elif rec.status == "AMBIGUOUS":
                ambiguous_list.append(f"{rec.nama_asli} → AMBIGUOUS")
            else:
                unmatched_list.append(f"{rec.nama_asli} → UNMATCHED")

            if str(item).lower().strip() != rec.nama_normalisasi:
                norm_changes.append(
                    {
                        "nama_asli": str(item),
                        "nama_normalisasi": rec.nama_normalisasi,
                        "nama_standar": rec.nama_wilayah_standar or "-",
                    }
                )

        return MappingReport(
            tingkat_wilayah="KAPANEWON",
            total_input=len(input_list),
            matched_count=len(matched_list),
            unmatched_count=len(unmatched_list),
            ambiguous_count=len(ambiguous_list),
            duplicate_count=len(duplicate_list),
            normalization_changes_count=len(norm_changes),
            records=records,
            matched_list=matched_list,
            unmatched_list=unmatched_list,
            ambiguous_list=ambiguous_list,
            duplicate_list=duplicate_list,
            normalization_changes_list=norm_changes,
        )


# ==============================================================================
# 5. STANDALONE AUDIT & TEST RUNNER
# ==============================================================================

def run_comprehensive_audit(project_root: Optional[Path] = None) -> Dict[str, Any]:
    """Menjalankan audit pemetaan komprehensif pada dataset riil proyek."""
    root = project_root or Path(__file__).resolve().parent
    standardizer = WilayahStandardizer()

    # 1. Uji Kasus Contoh Pengguna (Synthetic Verification)
    test_cases_kal = [
        "Kel. Srimulyo",
        "Srimulyo",
        "Kal. Srimulyo",
        "SRIMULYO",
        "Srigading",
        "Kalurahan Karang Tengah",
        "Karangtengah",
        "Sumber Agung",
        "Sumberagung",
        "Kebon Agung",
        "Kebonagung",
        "XYZ",
    ]
    report_synth_kal = standardizer.map_kalurahan_list(test_cases_kal)

    test_cases_kap = [
        "Kec. Banguntapan",
        "Kapanewon Banguntapan",
        "BANGUNTAPAN",
        "Kecamatan Dlingo",
        "Kap. Sewon",
        "Kapanewon Fiktif XYZ",
    ]
    report_synth_kap = standardizer.map_kapanewon_list(test_cases_kap)

    # 2. Uji Dataset Riil API/WFS Kalurahan & Kapanewon
    wfs_kal_file = root / "01_RAW_DATA" / "Geoportal_WFS" / "settlement_kalurahan.geojson"
    wfs_kap_file = root / "01_RAW_DATA" / "Geoportal_WFS" / "settlement_kapanewon.geojson"
    wfs_risk_file = root / "01_RAW_DATA" / "Geoportal_WFS" / "risk.geojson"

    real_kal_names = []
    if wfs_kal_file.exists():
        with open(wfs_kal_file, "r", encoding="utf-8") as f:
            data = json.load(f)
        real_kal_names = [f["properties"].get("wilayah") for f in data.get("features", [])]

    real_kap_names = []
    if wfs_kap_file.exists():
        with open(wfs_kap_file, "r", encoding="utf-8") as f:
            data = json.load(f)
        real_kap_names = [f["properties"].get("wilayah") for f in data.get("features", [])]

    real_risk_desa = []
    if wfs_risk_file.exists():
        with open(wfs_risk_file, "r", encoding="utf-8") as f:
            data = json.load(f)
        real_risk_desa = [f["properties"].get("desa") for f in data.get("features", [])]

    report_real_kal = standardizer.map_kalurahan_list(real_kal_names)
    report_real_kap = standardizer.map_kapanewon_list(real_kap_names)
    report_risk_desa = standardizer.map_kalurahan_list(real_risk_desa)

    # Simpan Laporan ke 02_VALIDATED_STANDARDIZED_DATA
    out_dir = root / "02_VALIDATED_STANDARDIZED_DATA"
    out_dir.mkdir(parents=True, exist_ok=True)

    df_report_kal = report_real_kal.to_dataframe()
    df_report_kal.to_csv(out_dir / "mapping_kalurahan_report.csv", index=False, encoding="utf-8-sig")

    df_report_kap = report_real_kap.to_dataframe()
    df_report_kap.to_csv(out_dir / "mapping_kapanewon_report.csv", index=False, encoding="utf-8-sig")

    df_report_risk = report_risk_desa.to_dataframe()
    df_report_risk.to_csv(out_dir / "mapping_risk_desa_report.csv", index=False, encoding="utf-8-sig")

    summary_audit = {
        "synthetic_test_kalurahan": {
            "total": report_synth_kal.total_input,
            "matched": report_synth_kal.matched_count,
            "unmatched": report_synth_kal.unmatched_count,
            "matched_samples": report_synth_kal.matched_list,
            "unmatched_samples": report_synth_kal.unmatched_list,
        },
        "synthetic_test_kapanewon": {
            "total": report_synth_kap.total_input,
            "matched": report_synth_kap.matched_count,
            "unmatched": report_synth_kap.unmatched_count,
            "matched_samples": report_synth_kap.matched_list,
            "unmatched_samples": report_synth_kap.unmatched_list,
        },
        "real_api_kalurahan": {
            "total": report_real_kal.total_input,
            "matched": report_real_kal.matched_count,
            "unmatched": report_real_kal.unmatched_count,
            "duplicates": report_real_kal.duplicate_count,
            "normalization_changes": report_real_kal.normalization_changes_count,
        },
        "real_api_kapanewon": {
            "total": report_real_kap.total_input,
            "matched": report_real_kap.matched_count,
            "unmatched": report_real_kap.unmatched_count,
            "duplicates": report_real_kap.duplicate_count,
            "normalization_changes": report_real_kap.normalization_changes_count,
        },
        "real_risk_desa": {
            "total": report_risk_desa.total_input,
            "matched": report_risk_desa.matched_count,
            "unmatched": report_risk_desa.unmatched_count,
            "duplicates": report_risk_desa.duplicate_count,
            "normalization_changes": report_risk_desa.normalization_changes_count,
        },
    }

    with open(out_dir / "audit_wilayah_normalization_summary.json", "w", encoding="utf-8") as f:
        json.dump(summary_audit, f, indent=2, ensure_ascii=False)

    return {
        "synthetic_kal": report_synth_kal,
        "synthetic_kap": report_synth_kap,
        "real_kal": report_real_kal,
        "real_kap": report_real_kap,
        "real_risk": report_risk_desa,
    }


if __name__ == "__main__":
    audit = run_comprehensive_audit()
    audit["synthetic_kal"].print_summary()
    audit["synthetic_kap"].print_summary()
    audit["real_kal"].print_summary()
    audit["real_kap"].print_summary()
    audit["real_risk"].print_summary()
