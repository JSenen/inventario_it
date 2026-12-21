"""Genera documentación estática, sin conectar con ninguna base de datos.

Requiere Python 3 y Graphviz (dot). No ejecuta SQL ni lee configuraciones.
El análisis es orientativo: no interpreta PHP ni todas las variantes de DDL.
"""
from pathlib import Path
import html
import json
import re
import subprocess

ROOT = Path(__file__).resolve().parents[2]
OUT = Path(__file__).resolve().parent
tables = {}
edges = set()


def balanced(text, start):
    depth, quote, i = 1, None, start
    while i < len(text):
        c = text[i]
        if quote:
            if c == "\\":
                i += 2
                continue
            if c == quote:
                quote = None
        elif c in "'\"`":
            quote = c
        elif c == "(":
            depth += 1
        elif c == ")":
            depth -= 1
            if depth == 0:
                return text[start:i]
        i += 1
    raise ValueError("DDL sin cierre")


def split_columns(body):
    # Las comas dentro de ENUM, DECIMAL e índices no separan columnas.
    depth, quote, start = 0, None, 0
    for i, c in enumerate(body):
        if quote:
            if c == quote and (i == 0 or body[i - 1] != "\\"):
                quote = None
        elif c in "'\"`":
            quote = c
        elif c == "(":
            depth += 1
        elif c == ")":
            depth -= 1
        elif c == "," and depth == 0:
            yield body[start:i].strip()
            start = i + 1
    yield body[start:].strip()


def ingest(name, body, source):
    t = tables.setdefault(name, {"columns": {}, "pk": set(), "sources": set()})
    t["sources"].add(source)
    for part in split_columns(body):
        m = re.match(r"`?(\w+)`?\s+((?:VAR)?CHAR\([^)]*\)|(?:BIG|TINY|SMALL|MEDIUM)?INT(?:\([^)]*\))?|DECIMAL\([^)]*\)|ENUM\([^)]*\)|TIMESTAMP|DATETIME|DATE|LONGTEXT|MEDIUMTEXT|TEXT|LONGBLOB|BLOB|BOOLEAN)(?=\s|$)", part, re.I)
        if m:
            col, typ = m.groups()
            t["columns"][col] = typ.upper()
            if "PRIMARY KEY" in part.upper():
                t["pk"].add(col)
    for m in re.finditer(r"PRIMARY KEY\s*\(([^)]+)\)", body, re.I):
        t["pk"].update(x.strip().strip("`") for x in m[1].split(","))
    for m in re.finditer(r"FOREIGN KEY\s*\(([^)]+)\)\s*REFERENCES\s*`?(\w+)`?\s*\(([^)]+)\)", body, re.I):
        col, parent, target = m.groups()
        edges.add((name, col.replace("`", "").strip(), parent, target.replace("`", "").strip(), "fk"))


# Solo definiciones del proyecto; nunca volcados de datos, tests ni vendor.
files = sorted((ROOT / "db").glob("*.sql"))
files += [ROOT / "laptop-loans/laptop_loans.sql"]
files += sorted(p for p in (ROOT / "web").rglob("*.php")
                if not {"vendor", "tests", "assets"}.intersection(p.relative_to(ROOT / "web").parts))
for path in files:
    text = re.sub(r"--[^\n]*", "", path.read_text())
    source = str(path.relative_to(ROOT))
    for m in re.finditer(r"CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?(\w+)`?\s*\(", text, re.I):
        ingest(m[1], balanced(text, m.end()), source)
    for m in re.finditer(r"ALTER\s+TABLE\s+`?(\w+)`?\s+([^;]+);", text, re.I):
        # No documentar tablas históricas importadas que carecen de CREATE.
        if m[1] not in tables:
            continue
        body = re.sub(r"\bADD\s+(?:COLUMN\s+)?(?:IF\s+NOT\s+EXISTS\s+)?", "", m[2], flags=re.I)
        ingest(m[1], body, source)

# Estos CREATE se construyen con variables PHP; se transcriben explícitamente.
ingest("telefonos_ip_marcas", "id INT PRIMARY KEY,nombre VARCHAR(100),clave VARCHAR(100),version INT", "web/includes/telefonos_ip_catalogo_schema.php")
ingest("telefonos_ip_modelos", "id INT PRIMARY KEY,marca_id INT,nombre VARCHAR(100),clave VARCHAR(100),imagen VARCHAR(255),activo INT,version INT", "web/includes/telefonos_ip_catalogo_schema.php")
ingest("actividad_logs", "usuario_id INT,entidad VARCHAR(60),entidad_id VARCHAR(100),cambios LONGTEXT,solicitud_id CHAR(32),visibilidad VARCHAR(12)", "web/includes/logger.php (adiciones dinámicas)")
ingest("directorio_tip_auditoria", "ip VARCHAR(45),ruta VARCHAR(255),metodo VARCHAR(10),solicitud_id CHAR(32)", "web/includes/directorio_tip.php (adiciones dinámicas)")
for name in ("departamentos", "secciones"):
    ingest(name, "extension VARCHAR(20),correo VARCHAR(150)", "web/includes/telefonia_organizacion.php (adiciones dinámicas)")
for child, parent in [("actividad_logs_archivo", "actividad_logs"), ("directorio_tip_auditoria_archivo", "directorio_tip_auditoria")]:
    tables[child] = {"columns": dict(tables[parent]["columns"]), "pk": set(tables[parent]["pk"]), "sources": {"web/includes/logs_consulta.php (CREATE LIKE)"}}

# Relaciones lógicas verificadas en consultas y operaciones de los módulos.
# No se convierten en claves foráneas ni se presupone integridad referencial.
logical = [
    ("telefonos_ip_modelos", "marca_id", "telefonos_ip_marcas", "id"),
    ("telefonos_ip", "modelo_id", "telefonos_ip_modelos", "id"),
    ("telefonos_ip", "fisica_id", "ubicaciones_fisicas", "id"),
    ("ubicaciones_fisicas", "padre_id", "ubicaciones_fisicas", "id"),
    ("ubicaciones_tecnicas_sap", "codigo_superior", "ubicaciones_tecnicas_sap", "codigo"),
    ("activos_ubicaciones", "fisica_id", "ubicaciones_fisicas", "id"),
    ("activos_ubicaciones", "sap_codigo", "ubicaciones_tecnicas_sap", "codigo"),
    ("equivalencias_sap", "departamento_sap / seccion_sap", "ubicaciones_tecnicas_sap", "codigo"),
    ("renovaciones", "equipo_old_id / equipo_new_id / mon_nuevo_id", "equipos", "id"),
    ("renovaciones_telefonos", "tel_old_id / tel_new_id", "telefonos", "id"),
    ("traslados_sap_equipos", "equipo_id", "equipos", "id"),
    ("actividad_logs", "usuario_id", "usuarios", "id"),
    ("directorio_tip_auditoria", "usuario_id", "usuarios", "id"),
    ("planos_red", "actualizado_por", "usuarios", "id"),
]
for child, field, parent, target in logical:
    edges.add((child, field, parent, target, "logica"))
for child, discriminator, field, parents in [
    ("activos_ubicaciones", "tipo", "activo_id", ["equipos", "telefonos", "sims"]),
    ("adjuntos_activos", "entity_type", "entity_id", ["equipos", "telefonos", "sims"]),
    ("bajas_definitivas_items", "activo_tipo", "activo_id", ["equipos", "telefonos"]),
]:
    for parent in parents:
        edges.add((child, f"{discriminator} + {field}", parent, "id", "logica"))

groups = {
    "equipos": ("Equipos, redes y mantenimiento", "#2563eb", "equipos redes ips_equipos licencias licencias_asignadas pc_monitores equipo_dock averias averias_control averias_actuaciones equipos_movimientos equipos_verificaciones renovaciones traslados_sap_equipos planos_red tipos_equipo tipos_servicio estados_equipo".split()),
    "telefonia": ("Telefonía móvil, SIM y telefonía IP", "#0891b2", "telefonos sims telefono_sim equipo_sim partes_telefono renovaciones_telefonos telefonos_ip telefonos_ip_marcas telefonos_ip_modelos".split()),
    "organizacion": ("Ubicación física, organización y SAP", "#7c3aed", "ubicaciones_fisicas activos_ubicaciones ubicaciones_tecnicas_sap equivalencias_sap ubicaciones departamentos secciones departamentos_secciones ramas_locales ramas_extensiones secciones_excluidas departamentos_excluidos".split()),
    "materiales": ("Materiales, adjuntos y bajas", "#d97706", "materiales materiales_movimientos materiales_compatibilidad adjuntos_activos bajas_definitivas_lotes bajas_definitivas_items".split()),
    "seguridad": ("Usuarios, directorio y auditoría", "#475569", "usuarios directorio_tip directorio_tip_accesos directorio_tip_auditoria actividad_logs actividad_logs_archivo directorio_tip_auditoria_archivo logs_politica".split()),
    "prestamos": ("Préstamos de formación · base laptop_loans", "#059669", "laptops people courses handovers locations".split()),
}
assigned = {t for _, _, names in groups.values() for t in names}
assert not (tables.keys() - assigned), f"Tablas sin módulo: {tables.keys() - assigned}"
assert not (assigned - tables.keys()), f"Tablas no encontradas: {assigned - tables.keys()}"
for child, _, parent, _, _ in edges:
    assert child in tables and parent in tables, (child, parent)


def q(value):
    return json.dumps(value, ensure_ascii=False)


def node(name, color, detail=False):
    rows = [f'<TR><TD BGCOLOR="{color}"><FONT COLOR="white"><B>{html.escape(name)}</B></FONT></TD></TR>']
    if detail:
        for field, typ in tables[name]["columns"].items():
            prefix = "PK · " if field in tables[name]["pk"] else ""
            rows.append(f'<TR><TD ALIGN="LEFT">{html.escape(prefix + field + " : " + typ)}</TD></TR>')
    return f'{q(name)} [label=<<TABLE BORDER="0" CELLBORDER="0" CELLSPACING="0" CELLPADDING="7">{"".join(rows)}</TABLE>>];'


def render(filename, title, names, detail=False, overview=False):
    names = set(names)
    lines = ['digraph G {', 'graph [rankdir=LR, bgcolor="#f8fafc", pad=0.5, nodesep=0.35, ranksep=0.9, fontname="Helvetica", fontsize=24, labelloc=t, compound=true, overlap=false];',
             f'label={q(title + chr(10) + "Repositorio 11a1f3e · 21/12/2026 · no conectado al servidor" + chr(10) + "Flecha: tabla dependiente → tabla referenciada | continua: FK en DDL | discontinua: relación lógica" + chr(10) + ("Campos extraídos de CREATE/ALTER estáticos; pueden faltar adiciones dinámicas de PHP." if detail else "Vista general de tablas; consultar diagramas por módulos para los campos."))};',
             'node [shape=plain, fontname="Helvetica", fontsize=11];',
             'edge [fontname="Helvetica", fontsize=9, arrowsize=0.65, color="#64748b"];']
    for key, (title_group, color, members) in groups.items():
        shown = names.intersection(members)
        if not shown:
            continue
        lines += [f'subgraph cluster_{key} {{', f'label={q(title_group)}; fontsize=17; style="rounded"; color="{color}";']
        lines += [node(name, color, detail) for name in sorted(shown)]
        lines.append('}')
    for child, field, parent, target, kind in sorted(edges):
        if child not in names or parent not in names:
            continue
        style = "solid" if kind == "fk" else "dashed"
        label = "" if overview else f'{field} → {target}'
        lines.append(f'{q(child)} -> {q(parent)} [style={style}, label={q(label)}];')
    lines.append('}')
    dot = OUT / (filename + ".dot")
    dot.write_text("\n".join(lines) + "\n")
    for fmt in ("svg", "png"):
        subprocess.run(["dot", f"-T{fmt}", "-Gdpi=110", str(dot), "-o", str(OUT / (filename + "." + fmt))], check=True)


render("bbdd-general", "Inventario IT · mapa de estructura y relaciones", tables, overview=True)
for key, (title, _, names) in groups.items():
    # Contexto: incluir las tablas directamente conectadas del resto de módulos.
    context = set(names)
    for child, _, parent, _, _ in edges:
        if child in names:
            context.add(parent)
    render("bbdd-" + key, title, context, detail=True)

catalog = {name: {**t, "pk": sorted(t["pk"]), "sources": sorted(t["sources"])} for name, t in sorted(tables.items())}
(OUT / "estructura.json").write_text(json.dumps({"tables": catalog, "relationships": sorted(edges)}, ensure_ascii=False, indent=2) + "\n")
print(f"Generados 7 diagramas SVG/PNG: {len(tables)} tablas y {len(edges)} relaciones documentadas.")

# Visor local: todas las imágenes y estilos se resuelven sin internet.
links = [("general", "Mapa general")] + [(k, v[0]) for k, v in groups.items()]
cards = "".join(f'<a href="bbdd-{k}.svg" target="_blank">{html.escape(title)}</a>' for k, title in links)
(OUT / "index.html").write_text('''<!doctype html>
<html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width">
<title>Estructura de la base de datos · Inventario IT</title>
<style>body{font:16px system-ui;margin:32px;background:#f8fafc;color:#172554;max-width:1200px}
nav{display:flex;flex-wrap:wrap;gap:12px;margin:24px 0}a{color:#1d4ed8}
nav a{padding:14px;background:white;border:1px solid #cbd5e1;border-radius:8px}
img{width:100%;background:white;border:1px solid #cbd5e1}p{line-height:1.6}</style>
<h1>Inventario IT · estructura y relaciones</h1>
<p>58 tablas agrupadas por módulos. Diagramas derivados del repositorio 11a1f3e,
21/12/2026; no se ha consultado la base instalada. Los campos se extraen de DDL
estático y de adiciones dinámicas transcritas: pueden faltar cambios específicos
del servidor o de otras migraciones. No se muestran registros ni credenciales.</p>
<p>Las flechas apuntan de la tabla dependiente a la referenciada.
Línea continua: clave foránea declarada en el DDL. Discontinua: relación lógica
gestionada por la aplicación. La ausencia de línea no garantiza independencia.
Las asignaciones por nombre o TIP y las referencias dentro de JSON no se representan
de forma exhaustiva. Las tablas de préstamos pertenecen a otra base.</p>
<p>Selecciona un módulo para ver campos y tipos. Cada SVG se abre en una pestaña
y permite ampliar sin perder nitidez. También hay versiones PNG en esta carpeta.
Este visor funciona sin internet; basta con copiar la carpeta completa.</p>
<nav>''' + cards + '''</nav><a href="bbdd-general.svg"><img src="bbdd-general.svg"
alt="Mapa general de tablas y relaciones de Inventario IT"></a></html>''')
