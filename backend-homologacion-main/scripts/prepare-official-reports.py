"""Build parameterized copies of the two supplied institutional Word models.

Originals are read locally, never committed. Static Word content, headers,
footers, styles and section settings are retained. Only variable content and
the embedded comparative image are replaced. lxml is a build-time tool only.
"""
from pathlib import Path
from copy import deepcopy
import argparse
import hashlib
import json
import zipfile
from lxml import etree as E

W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main'
NS = {'w': W}


def substitute(paragraph, old, new):
    nodes = paragraph.findall('.//w:t', NS)
    text = ''.join(n.text or '' for n in nodes)
    while old in text:
        start = text.index(old)
        end = start + len(old)
        offset = 0
        inserted = False
        for node in nodes:
            value = node.text or ''
            next_offset = offset + len(value)
            if next_offset > start and offset < end:
                before = value[:max(0, start - offset)]
                after = value[max(0, end - offset):] if end < next_offset else ''
                node.text = before + (new if not inserted else '') + after
                inserted = True
            offset = next_offset
        text = ''.join(n.text or '' for n in nodes)


def cell(text, width, color, span=1, bold=False):
    tc = E.Element(f'{{{W}}}tc')
    props = E.SubElement(tc, f'{{{W}}}tcPr')
    E.SubElement(props, f'{{{W}}}tcW', {f'{{{W}}}w': str(width), f'{{{W}}}type': 'dxa'})
    E.SubElement(props, f'{{{W}}}shd', {f'{{{W}}}fill': color})
    if span > 1:
        E.SubElement(props, f'{{{W}}}gridSpan', {f'{{{W}}}val': str(span)})
    p = E.SubElement(tc, f'{{{W}}}p')
    pp = E.SubElement(p, f'{{{W}}}pPr')
    E.SubElement(pp, f'{{{W}}}spacing', {f'{{{W}}}after': '0', f'{{{W}}}before': '0'})
    E.SubElement(pp, f'{{{W}}}jc', {f'{{{W}}}val': 'center'})
    run = E.SubElement(p, f'{{{W}}}r')
    rp = E.SubElement(run, f'{{{W}}}rPr')
    E.SubElement(rp, f'{{{W}}}rFonts', {f'{{{W}}}ascii': 'Arial Narrow', f'{{{W}}}hAnsi': 'Arial Narrow'})
    E.SubElement(rp, f'{{{W}}}sz', {f'{{{W}}}val': '16'})
    if bold:
        E.SubElement(rp, f'{{{W}}}b')
    for index, line in enumerate(text.split('\n')):
        if index: E.SubElement(run, f'{{{W}}}br')
        E.SubElement(run, f'{{{W}}}t').text = line
    return tc


def comparison_table(recognition):
    pixels = [25, 33, 115, 39, 32, 130, 36, 45, 83] if recognition else [25, 33, 71, 110, 19, 32, 52, 23, 29, 112, 19, 34, 49, 88]
    target_width = 7605 if recognition else 9071
    widths = [round(x * target_width / sum(pixels)) for x in pixels]
    widths[-1] += target_width - sum(widths)
    # The homologation model has two numbering columns: 7 origin + 7 destination.
    table = E.Element(f'{{{W}}}tbl')
    props = E.SubElement(table, f'{{{W}}}tblPr')
    E.SubElement(props, f'{{{W}}}tblW', {f'{{{W}}}w': str(sum(widths)), f'{{{W}}}type': 'dxa'})
    margins = E.SubElement(props, f'{{{W}}}tblCellMar')
    for side in ['top', 'bottom', 'left', 'right']:
        E.SubElement(margins, f'{{{W}}}{side}', {f'{{{W}}}w': '40', f'{{{W}}}type': 'dxa'})
    E.SubElement(props, f'{{{W}}}tblLayout', {f'{{{W}}}type': 'fixed'})
    borders = E.SubElement(props, f'{{{W}}}tblBorders')
    for side in ['top', 'left', 'bottom', 'right', 'insideH', 'insideV']:
        E.SubElement(borders, f'{{{W}}}{side}', {f'{{{W}}}val': 'single', f'{{{W}}}sz': '4', f'{{{W}}}color': '000000'})
    grid = E.SubElement(table, f'{{{W}}}tblGrid')
    for width in widths:
        E.SubElement(grid, f'{{{W}}}gridCol', {f'{{{W}}}w': str(width)})
    split = 4 if recognition else 7
    pairs = [('${universidad_origen}', 'Universidad Estatal de Bolívar'), ('CARRERA ${carrera_origen}', 'CARRERA ${carrera}')]
    if recognition:
        pairs.append(('Malla Antigua', 'Malla Vigente'))
    else:
        pairs[1] = ('CARRERA ${carrera_origen}\nModalidad ${modalidad_origen}', 'CARRERA ${carrera}\nMODALIDAD ${modalidad}')
    for index, (left, right) in enumerate(pairs):
        row = E.SubElement(table, f'{{{W}}}tr', {f'{{{W}}}rsidR': '00000000'})
        E.SubElement(E.SubElement(row, f'{{{W}}}trPr'), f'{{{W}}}tblHeader')
        row.append(cell(left, sum(widths[:split]), 'FBE5D6', split, True))
        if recognition and index == 0:
            row.append(cell(right, sum(widths[split:]), 'E2EFDA', len(widths)-split, True))
        else:
            row.append(cell(right, sum(widths[split:-1]), 'E2EFDA', len(widths)-split-1, True))
            first = index == (1 if recognition else 0)
            final = cell('Informe Final' if first else '', widths[-1], 'E2EFDA', bold=True)
            E.SubElement(final.find('w:tcPr', NS), f'{{{W}}}vMerge', {f'{{{W}}}val': 'restart' if first else 'continue'})
            row.append(final)
    headings = ['No.', 'Ciclo', 'Asignatura', 'Calif.', 'Ciclo', 'Asignatura', 'Calif.', 'Similitud %', 'Resultado'] if recognition else ['No.', 'Ciclo', 'Periodo', 'Asignatura', 'Cr.', 'Calif.', 'Status', 'No.', 'Ciclo', 'Asignatura', 'Cr.', 'Calif.', '% de coincidencia', 'Resultado']
    values = ['fila', 'ciclo_origen', 'origen', 'calificacion_origen', 'ciclo_destino', 'destino', 'calificacion_destino', 'coincidencia', 'resultado'] if recognition else ['fila', 'ciclo_origen', 'periodo_origen', 'origen', 'creditos_origen', 'calificacion_origen', 'estado_origen', 'numero_destino', 'ciclo_destino', 'destino', 'creditos_destino', 'calificacion_destino', 'coincidencia', 'resultado']
    for texts, header in [(headings, True), (['${'+v+'}' for v in values], False)]:
        row = E.SubElement(table, f'{{{W}}}tr', {f'{{{W}}}rsidR': '00000000'})
        if header:
            E.SubElement(E.SubElement(row, f'{{{W}}}trPr'), f'{{{W}}}tblHeader')
        for i, value in enumerate(texts):
            row.append(cell(value, widths[i], 'FBE5D6' if i < split else 'E2EFDA', bold=header))
    return table


def build(source, destination, recognition):
    with zipfile.ZipFile(source) as archive:
        contents = {n: archive.read(n) for n in archive.namelist()}
    root = E.fromstring(contents['word/document.xml'])
    paragraphs = root.findall('.//w:p', NS)
    common = {
        'La señorita': '${articulo_estudiante_mayuscula} ${tratamiento_estudiante}',
        'la señorita': '${articulo_estudiante} ${tratamiento_estudiante}',
        'La estudiante': '${articulo_estudiante_mayuscula} estudiante',
        'la estudiante': '${articulo_estudiante} estudiante',
        'portadora': '${portador_estudiante}',
        'Administración de Empresas': '${carrera}',
        'Ing. Eddy Stalin Alvarado Pacheco': '${coordinador_con_tratamiento}',
        'Ing. Eddy Alvarado': '${coordinador_con_tratamiento}',
        'Modalidad Presencial': 'Modalidad ${modalidad}',
        'modalidad presencial': 'modalidad ${modalidad}',
        'Vladimir Rivera Piñaloza': '${decano_nombre}',
        'Dr. Vladimir Rivera': '${decano_con_tratamiento}',
        'Doctor': '${decano_tratamiento}',
    }
    specific = {
        '008-2026- RECO-PAOII-AE': '${numero_oficio}',
        '12 de agosto del 2026': '${fecha_informe_larga}',
        'Angie Belén Llanos Pineda': '${estudiante}',
        '1728903780': '${cedula}',
        'oficio S/N del 07 de agosto de 2026': '${tipo_comunicacion} ${oficio_solicitud} del ${fecha_oficio_solicitud_larga}',
        'RPC-SO-13-No.228-2026': '${resolucion_ces}',
        '01 de abril del 2026': '${fecha_resolucion_ces_larga}',
        'ACU-CPUEP-SE-06-No.040-2026': '${acuerdo_ajustes}',
        '05 de mayo de 2026': '${fecha_acuerdo_ajustes_larga}',
        'R.C.D.S.ORD.FCAGEI-No.5.2-(2-12-2025)': '${referencia_plan_transicion}',
        'reconocimiento de 4 asignaturas': 'reconocimiento de ${total_asignaturas} asignaturas',
        '8 ciclos': '${ciclos_malla} ciclos',
        '8 niveles': '${ciclos_malla} niveles',
        'primer ciclo': '${ciclo_matricula}',
    } if recognition else {
        '01 -2026- HOM-PAOII-AE': '${numero_oficio}',
        '11 de agosto del 2026': '${fecha_informe_larga}',
        '11/08/2026': '${fecha_informe_corta}',
        'DAMARIS ANGELA CHANAGUANO AZOGUE': '${estudiante_mayusculas}',
        'Damaris Angela Chanaguano Azogue': '${estudiante}',
        '0250343597': '${cedula}',
        '17 de julio del 2026': '${fecha_solicitud_larga}',
        'un ciclo de estudio': '${ciclos_cursados} de estudio',
        'Contabilidad y Auditoría en Línea': '${carrera_origen} en ${modalidad_origen}',
        '931.0': '${puntaje_admision}',
        '684.0': '${puntaje_cohorte}',
        '7 de julio de 2026': '${fecha_movilidad_larga}',
        'RCU -008 -2026 -132': '${referencia_movilidad}',
        'Agosto 2026 - Diciembre 2026': '${periodo_academico}',
        'Primer Ciclo': '${ciclo_matricula}',
        'Fundamentos de Administración, Matemática I, Legislación': '${asignaturas_pendientes}',
        'la estudiante no Homologa materias en ciclos superiores': '${situacion_ciclos_superiores}',
    }
    for paragraph in paragraphs:
        for old, new in {**common, **specific}.items():
            substitute(paragraph, old, new)
    for paragraph in paragraphs:
        text = ''.join(n.text or '' for n in paragraph.findall('.//w:t', NS))
        if ('Se sugiere, salvo mejor criterio que' in text and 'se matricule' in text) or (('La estudiante' in text or '${articulo_estudiante_mayuscula} estudiante' in text) and 'salvo el mejor criterio' in text and 'matricularse' in text):
            substitute(paragraph, text, '${recomendacion_matricula}')
    # The comparative is an EMF picture in both originals; replace that data
    # region in place with a dynamic Word table, not at the end of the report.
    relationships = E.fromstring(contents['word/_rels/document.xml.rels'])
    image_ids = {r.get('Id') for r in relationships if r.get('Target', '').endswith('.emf')}
    replaced = False
    for paragraph in root.findall('.//w:p', NS):
        if any(v in image_ids for node in paragraph.iter() for v in node.attrib.values()):
            parent = paragraph.getparent()
            parent.replace(paragraph, comparison_table(recognition))
            replaced = True
            break
    assert replaced, 'No se encontró la comparativa original'
    tables = root.findall('./w:body/w:tbl', NS)
    for table in tables:
        for row in table.findall('w:tr', NS):
            cells = row.findall('w:tc', NS)
            text = ''.join(row.itertext())
            if len(cells) == 2 and ('Legislación' in text or '2026 PAO I' in text):
                keys = ['pendiente_ciclo', 'pendiente_asignaturas'] if recognition else ['ciclo_fila', 'ciclo_periodo']
                for c, key in zip(cells, keys):
                    nodes = c.findall('.//w:t', NS)
                    if nodes:
                        nodes[0].text = '${'+key+'}'
                        for node in nodes[1:]: node.text = ''
            if len(cells) == 3 and 'Lenguaje y Comunicación' in text:
                for c, key in zip(cells, ['aprobado_ciclo', 'aprobado_asignaturas', 'aprobado_cantidad']):
                    nodes = c.findall('.//w:t', NS)
                    if nodes:
                        nodes[0].text = '${'+key+'}'
                        for node in nodes[1:]: node.text = ''
    if 'docProps/core.xml' in contents:
        core = E.fromstring(contents['docProps/core.xml'])
        for node in core:
            if E.QName(node).localname in ['creator', 'lastModifiedBy']:
                node.text = 'Sistema de Homologación y Reconocimiento UEB'
        contents['docProps/core.xml'] = E.tostring(core, xml_declaration=True, encoding='UTF-8', standalone=True)
    contents['word/document.xml'] = E.tostring(root, xml_declaration=True, encoding='UTF-8', standalone=True)
    # Do not retain the student's original comparative data as hidden media.
    for name in list(contents):
        if name.endswith('.emf'): del contents[name]
    for rel in list(relationships):
        if rel.get('Id') in image_ids: relationships.remove(rel)
    contents['word/_rels/document.xml.rels'] = E.tostring(relationships, xml_declaration=True, encoding='UTF-8', standalone=True)
    with zipfile.ZipFile(destination, 'w', zipfile.ZIP_DEFLATED) as archive:
        for name, data in contents.items(): archive.writestr(name, data)
    return {'source_sha256': hashlib.sha256(source.read_bytes()).hexdigest(), 'template_sha256': hashlib.sha256(destination.read_bytes()).hexdigest(), 'source_name': source.name}


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('source_directory', type=Path)
    args = parser.parse_args()
    output = Path(__file__).resolve().parents[1] / 'resources/official-reports'
    result = {}
    for kind, filename in [('homologacion', 'H_F Damaris Chanaguano.docx'), ('reconocimiento', 'E_R Angie Llanos.docx')]:
        result[kind] = build(args.source_directory / filename, output / (kind+'.docx'), kind == 'reconocimiento')
    (output / 'manifest.json').write_text(json.dumps(result, ensure_ascii=False, indent=2), encoding='utf-8')
