from pathlib import Path

root = Path(r"C:\xampp\htdocs\SLearning")
guru = (root / "guru.php").read_text(encoding="utf-8")
css = (root / "assets/css/slearning-responsive.css").read_text(encoding="utf-8")

assert "min-width:850px" not in guru, "guru.php still forces an 850px table"
assert 'class="table-rekap"' in guru, "rekap table is missing the table-rekap class"
assert "min-width:640px" not in guru, "table width must live in CSS, not inline style"
assert "padding:16px" not in guru, "table cell padding must live in CSS, not inline style"

assert ".table-rekap {" in css, "responsive CSS is missing the table-rekap rule"
assert "min-width: 640px;" in css, "responsive CSS is missing the base table width"
assert "min-width: 560px;" in css, "responsive CSS is missing the mobile table width"
assert css.index(".table-rekap {") < css.index("@media (prefers-reduced-motion: reduce)"), \
    "table-rekap rule must be before the reduced-motion block"

print("task3 structure: PASS")
