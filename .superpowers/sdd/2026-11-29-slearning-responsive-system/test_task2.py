import re
from pathlib import Path

root = Path(r"C:\xampp\htdocs\SLearning")
pages = [
    "index.php", "tentang.php", "login.php", "murid.php", "guru.php",
    "waka.php", "quiziz.php", "quiziz_murid.php", "kelas.php",
    "profil.php", "cek-db.php",
]

for name in pages:
    text = (root / name).read_text(encoding="utf-8")
    assert text.count("slearning-responsive.css") == 1, f"{name}: expected exactly one responsive link"

    link_at = text.find("slearning-responsive.css")
    last_style = text.rfind("</style>")
    last_shared = text.rfind('href="assets/css/slearning.css"')
    last_css = max(last_style, last_shared)
    assert link_at > last_css, f"{name}: responsive link must be after the last CSS block"

for name in ("guru.php", "waka.php", "index.php", "tentang.php"):
    text = (root / name).read_text(encoding="utf-8")
    assert not re.search(r"overflow-x\s*:\s*hidden", text), f"{name}: body still hides overflow"

print("task2 structure: PASS")
