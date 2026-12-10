import re
import pathlib

path = pathlib.Path(__file__).resolve().parents[2] / "Postman" / "Wizard" / "NewWizard.php"
c = path.read_text(encoding="utf-8")
orig = c
c = re.sub(
    r"value=\"'\.\$([a-zA-Z0-9_]+)\.'\"",
    r"value=\"' . esc_attr( $\1 ) . '\"",
    c,
)
c = re.sub(
    r"href=\"'\.\$([a-zA-Z0-9_]+)\.'\"",
    r"href=\"' . esc_url( $\1 ) . '\"",
    c,
)
c = c.replace("esc_attr( __( ", "esc_attr__( ")
if c != orig:
    path.write_text(c, encoding="utf-8")
    print("updated", path)
else:
    print("no changes")