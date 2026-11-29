from pathlib import Path

css = Path(r"C:\xampp\htdocs\SLearning\assets\css\slearning-responsive.css")

assert css.exists(), "responsive stylesheet is missing"

text = css.read_text(encoding="utf-8")
required = [
    "--space-1: 8px;",
    "--space-5: 32px;",
    "@media (max-width: 680px)",
    ".nav-tab {",
    "min-height: 44px;",
    ".modal-content,",
    ".opsi-grid {",
    "@media (prefers-reduced-motion: reduce)",
]
for needle in required:
    assert needle in text, f"missing CSS rule: {needle}"

print("task1 structure: PASS")
