#!/usr/bin/env python3
"""Builds the mockup: index.html (plain) and, with a canvas dir as argument, the Design canvas artboards."""
import json
import shutil
import sys
from html import escape as e
from pathlib import Path

HERE = Path(__file__).parent

SPS = [
    ('', 'Sin SP', ''),
    ('nominas', 'Portal de nóminas', 'https://nominas.example.org/saml/metadata'),
    ('biblioteca', 'Biblioteca digital', 'https://biblioteca.example.org/shibboleth'),
    ('campus', 'Campus virtual', 'https://campus.example.org/sp'),
    ('correo', 'Correo web', 'https://correo.example.org/saml2/metadata'),
    ('reservas', 'Reserva de espacios', 'urn:example:reservas'),
    ('wiki', 'https://wiki.example.org/simplesaml/module.php/saml/sp/metadata.php/default-sp', ''),
]
IDP = 'https://idp.example.org/saml2/idp/metadata.php'

FIXTURES = {
    'staff': {'uid': ['staff'], 'mail': ['Staff@example.org'], 'givenName': ['Sam'], 'sn': ['Staff'],
              'eduPersonAffiliation': ['member', 'staff'], 'employeeNumber': ['1042']},
    'student': {'uid': ['student'], 'mail': ['student@example.org'], 'givenName': ['Sky'], 'sn': ['Student'],
                'eduPersonAffiliation': ['member', 'student']},
    'guest': {'mail': ['guest@example.net'], 'eduPersonAffiliation': ['affiliate']},
}
FIXTURE_STATE = {'staff': 'allowed', 'student': 'denied', 'guest': 'failed'}

ORIGIN = {'config': 'config.php', 'idp': 'IdP', 'sp': 'SP'}
KNOWN = ['schacHomeOrganization', 'uid', 'mail', 'givenName', 'sn', 'displayName', 'eduPersonAffiliation', 'eduPersonScopedAffiliation',
         'eduPersonPrincipalName', 'eduPersonTargetedID', 'employeeNumber', 'sandboxMarker']


def attr(name):
    return f'<b class="urt-attr">{e(name)}</b>'


def val(value, old=False):
    return f'<code class="urt-val{" urt-val--old" if old else ""}">{e(value)}</code>'


def vals(values):
    return ' '.join(val(v) for v in values)


def badge(tone, text, title=''):
    t = f' title="{e(title)}"' if title else ''
    return f'<span class="urt-badge urt-badge--{tone}"{t}>{text}</span>'


def scalar(value):
    if isinstance(value, bool):
        return val('true' if value else 'false')
    return attr(value) if value in KNOWN else val(str(value))


def kv(config):
    """The one representation of any filter: its configuration as typed tokens (key, attribute, value)."""
    rows, positional = [], [(k, v) for k, v in config.items() if isinstance(k, int)]
    if positional:
        first, last = positional[0][0], positional[-1][0]
        label = str(first) if first == last else f'{first}–{last}'
        rows.append((label, f'<span class="urt-vals">{" ".join(scalar(v) for _, v in positional)}</span>'))
    for key, value in config.items():
        if isinstance(key, int):
            continue
        dt = attr(key) if key in KNOWN else e(key)
        if isinstance(value, dict):
            dd = f'<details class="urt-fold"><summary>{len(value)} claves</summary>{kv(value)}</details>'
        elif isinstance(value, list):
            dd = f'<span class="urt-vals">{" ".join(scalar(v) for v in value)}</span>'
        else:
            dd = scalar(value)
        rows.append((dt, dd))
    return '<dl class="urt-kv">' + ''.join(f'<div class="urt-kv-row"><dt>{dt}</dt><dd>{dd}</dd></div>' for dt, dd in rows) + '</dl>'


def origin_html(origin, cls=''):
    cls_html = f'<span class="urt-cls">{e(cls)}</span>' if cls else ''
    return f'<span class="urt-origin">{ORIGIN[origin]}</span>{cls_html}'


def card(fid, name, cls, origin, config, problems=(), sp=None, error=''):
    off = ''
    if sp:
        off = f' data-urt-sp-only="{sp}"' + ('' if sp == 'nominas' else ' data-urt-off="sp"')
    title = (f'<h3 class="urt-card-title">{e(name)}</h3>' if name
             else f'<h3 class="urt-card-title urt-card-title--class">{e(cls)}</h3>')
    badges = ''.join(badge(tone, text, tip) for tone, text, tip in problems)
    err = f'<p class="urt-note urt-note--err"><code>{e(error)}</code></p>' if error else ''
    return f"""
<li class="urt-card urt-o-{origin}{' urt-card--err' if error else ''}" id="urt-f{fid}" data-urt-card-origin="{origin}" data-urt-flags="{'warn' if any(tone == 'err' for tone, _, _ in problems) else ''}"{off}>
<span class="urt-prio" title="Prioridad">{fid}</span>
<div class="urt-card-id"><div class="urt-card-head">{title}{badges}</div>
<p class="urt-meta">{origin_html(origin, cls if name else '')}</p></div>
<div class="urt-card-cfg">{err}{kv(config)}</div>
<div class="urt-card-actions"><a class="urt-link" href="#urt-panel-filter" data-urt-test="{fid}">Probar</a></div>
</li>"""


SKIP = ('off', 'Se omite al simular', 'Necesita la interacción del usuario')
CONFIGS = [
    (5, 'Organización de origen', 'core:AttributeAdd', 'sp', {'schacHomeOrganization': ['example.org']}, [], 'nominas', ''),
    (10, '', 'core:AttributeMap', 'config', {0: 'oid2name'}, [], None, ''),
    (20, 'Marcador de sandbox', 'core:AttributeAdd', 'config', {'sandboxMarker': ['e2e']}, [], None, ''),
    (21, 'Marcador de sandbox alterado', 'core:AttributeAlter', 'config',
     {'subject': 'sandboxMarker', 'pattern': '/^e2e$/', 'replacement': 'e2e-altered'}, [], None, ''),
    (30, 'Afiliación con ámbito', 'core:ScopeAttribute', 'config',
     {'scopeAttribute': 'mail', 'sourceAttribute': 'eduPersonAffiliation', 'targetAttribute': 'eduPersonScopedAffiliation'}, [], None, ''),
    (40, 'Nombre completo desde RR. HH.', '\\Example\\Auth\\Process\\HrFullName', 'config',
     {'endpoint': 'https://hr.example.org/api/v2', 'source': 'uid', 'target': 'displayName',
      'fallback': {'given': 'givenName', 'family': 'sn'}, 'cache': {'ttl': 300, 'store': 'memcache'}}, [], None, ''),
    (50, 'Afiliación por defecto', 'core:AttributeAdd', 'idp',
     {'%precondition': "return !isset($attributes['eduPersonAffiliation']);", 'eduPersonAffiliation': ['member']}, [], None, ''),
    (55, '', 'core:AttributeCopy', 'idp', {'uid': 'eduPersonPrincipalName'}, [], None, ''),
    (60, 'Identificador por SP', 'core:TargetedID', 'idp', {'identifyingAttribute': 'uid'}, [], None, ''),
    (61, '', 'core:TargetedID', 'idp', {'%name': 'Identificador persistente', 'identifyingAttribute': 'mail', 'nameId': True},
     [('err', '%name sin soporte', 'Este SimpleSAMLphp no admite %name: se enviaría al SP como atributo')], None, ''),
    (70, 'Solo personal', 'authorize:Authorize', 'sp',
     {'regex': True, 'eduPersonAffiliation': ['/^staff$/', '/^faculty$/']}, [], 'nominas', ''),
    (72, 'Sincronizar con el directorio', '\\Example\\Auth\\Process\\LegacySync', 'sp',
     {'directory': 'ldaps://ldap.example.org'}, [('err', 'No carga', '')], 'biblioteca',
     'Class "Example\\Auth\\Process\\LegacySync" not found'),
    (75, 'Atributos de nóminas para el portal del empleado (SP)', 'core:AttributeLimit', 'sp',
     dict(enumerate(['schacHomeOrganization', 'uid', 'mail', 'displayName', 'eduPersonAffiliation', 'eduPersonScopedAffiliation', 'eduPersonTargetedID'])),
     [], 'nominas', ''),
    (80, 'Correo en minúsculas', 'core:PHP', 'sp',
     {'code': "$attributes['mail'] = array_map('strtolower', $attributes['mail']);"}, [], 'nominas', ''),
    (90, 'Consentimiento', 'consent:Consent', 'idp', {'store': 'consent:Cookie', 'focus': 'yes', 'checked': True}, [SKIP], None, ''),
    (95, 'Registro de acceso', 'core:Log', 'config', {'level': 'debug'},
     [('off', 'Se omite al simular', 'Solo escribe en el log')], None, ''),
]


def cards():
    return ''.join(card(fid, name, cls, origin, config, problems, sp, error)
                   for fid, name, cls, origin, config, problems, sp, error in CONFIGS)


# ---- Diff and trace ----

MARK = {'add': ('+', 'nuevo'), 'chg': ('~', 'cambiado'), 'del': ('−', 'quitado'), 'same': ('', '')}


def diff(kind, name, values, old=None, by=None):
    glyph, label = MARK[kind]
    mark = (f'<span class="urt-diff-mark" title="{label}"><span aria-hidden="true">{glyph}</span>'
            f'<span class="urt-sr">{label}</span></span>') if glyph else '<span class="urt-diff-mark"></span>'
    olds = ''.join(val(v, old=True) + ' ' for v in (old or []))
    link = f'<a class="urt-by" href="#urt-step-{by}" data-urt-step="{by}">{e(FILTERS[by][0])}</a>' if by else ''
    return (f'<li class="urt-diff urt-diff--{kind}">{mark}<span class="urt-diff-name">{attr(name)}{link}</span>'
            f'<span class="urt-vals">{olds}{vals(values)}</span></li>')


def removed(by, *rows):
    """Removed attributes grouped under the filter that removed them."""
    return (f'<li class="urt-diff-group urt-diff--del"><a class="urt-by" href="#urt-step-{by}" data-urt-step="{by}">{e(FILTERS[by][0])}</a>'
            f'<ul class="urt-diffs">{"".join(diff("del", n, v) for n, v in rows)}</ul></li>')


def diffs(*items):
    return '<ul class="urt-diffs">' + ''.join(items) + '</ul>'


FILTERS = {
    5: ('Organización de origen', 'core:AttributeAdd', 'sp'),
    10: ('core:AttributeMap', 'core:AttributeMap', 'config'), 20: ('Marcador de sandbox', 'core:AttributeAdd', 'config'),
    21: ('Marcador de sandbox alterado', 'core:AttributeAlter', 'config'), 30: ('Afiliación con ámbito', 'core:ScopeAttribute', 'config'),
    40: ('Nombre completo desde RR. HH.', '\\Example\\Auth\\Process\\HrFullName', 'config'),
    50: ('Afiliación por defecto', 'core:AttributeAdd', 'idp'), 55: ('core:AttributeCopy', 'core:AttributeCopy', 'idp'),
    60: ('Identificador por SP', 'core:TargetedID', 'idp'), 61: ('core:TargetedID', 'core:TargetedID', 'idp'),
    70: ('Solo personal', 'authorize:Authorize', 'sp'), 75: ('Atributos de nóminas para el portal del empleado (SP)', 'core:AttributeLimit', 'sp'),
    80: ('Correo en minúsculas', 'core:PHP', 'sp'), 90: ('Consentimiento', 'consent:Consent', 'idp'),
    95: ('Registro de acceso', 'core:Log', 'config'),
}
QUIET = {'same': ('off', 'Sin cambios'), 'pre': ('off', 'Condición falsa'), 'skip': ('off', 'Se omite al simular'), 'notrun': ('off', 'No ejecutado')}


def step(prio, status='', body='', tag=None):
    name, cls, origin = FILTERS[prio]
    quiet = status in QUIET
    if status == 'skip':
        tag = badge('off', 'Se omite al simular', SKIP_REASON[prio])
    tag = tag or (badge(*QUIET[status]) if quiet else '')
    return (f'<li class="urt-step urt-o-{origin}{" urt-step--err" if status == "err" else ""}" id="urt-step-{prio}" data-urt-step-id="{prio}"'
            f'{" data-urt-quiet=\"1\"" if quiet else ""}{" data-urt-skipped=\"1\"" if status == "skip" else ""}><span class="urt-prio">{prio}</span><div class="urt-step-main">'
            f'<div class="urt-step-head"><span class="urt-step-name">{e(name)}</span> <span class="urt-meta">{origin_html(origin, "" if name == cls else cls)}</span> {tag}</div>'
            f'{body}</div></li>')


SKIP_REASON = {90: 'Necesita la interacción del usuario', 95: 'Solo escribe en el log'}


def trace(steps, more=0):
    bar = f"""<div class="urt-trace-bar"><div class="urt-seg" role="group" aria-label="Pasos de la traza">
<button type="button" data-urt-trace-mode="changes" aria-pressed="true">Solo cambios</button>
<button type="button" data-urt-trace-mode="all" aria-pressed="false">Todos <span class="urt-count">+{more}</span></button>
</div></div>""" if more else ''
    return f"""<div data-urt-tracebox="1">{bar}
<ol class="urt-trace{'' if more else ' urt-trace--all'}">{''.join(steps)}</ol></div>"""


def tally(add, chg, dele):
    def chip(kind, text, title, n=1):
        return (f'<button type="button" class="urt-tchip{" urt-tchip--" + kind if kind else ""}" data-urt-diff-filter="{kind}" '
                f'aria-pressed="{"false" if kind else "true"}" title="{title}"{"" if n else " disabled=\"disabled\""}>{text}</button>')
    return ('<span class="urt-tally" role="group" aria-label="Filtrar atributos">' + chip('', 'Todos', 'Todos')
            + chip('add', f'+{add}', 'Nuevos', add) + chip('chg', f'~{chg}', 'Cambiados', chg)
            + chip('del', f'−{dele}', 'Quitados', dele) + '</span>')


def result_tabs(prefix, tabs):
    """tabs: (key, label, count, html). The same result component for the simulator and for a single filter."""
    tablist = ''.join(
        f'<button type="button" class="urt-tab" role="tab" id="{prefix}-tab-{k}" data-urt-tab="{k}" aria-controls="{prefix}-panel-{k}" '
        f'aria-selected="{"true" if i == 0 else "false"}">{label}{f" <span class=\"urt-count\">{n}</span>" if n else ""}</button>'
        for i, (k, label, n, _) in enumerate(tabs))
    panels = ''.join(
        f'<div role="tabpanel" id="{prefix}-panel-{k}" aria-labelledby="{prefix}-tab-{k}"{"" if i == 0 else " hidden=\"hidden\""}>{html}</div>'
        for i, (k, _, _, html) in enumerate(tabs))
    return f'<div class="urt-panel"><div class="urt-tabs urt-tabs--sub" role="tablist" aria-label="Resultado">{tablist}</div>{panels}</div>'


def common_steps(user):
    mail = {'staff': 'Staff@example.org', 'student': 'student@example.org', 'guest': 'guest@example.net'}[user]
    scope = mail.split('@')[1]
    aff = FIXTURES[user]['eduPersonAffiliation']
    return [
        step(5, body=diffs(diff('add', 'schacHomeOrganization', ['example.org']))),
        step(10, 'same'),
        step(20, body=diffs(diff('add', 'sandboxMarker', ['e2e']))),
        step(21, body=diffs(diff('chg', 'sandboxMarker', ['e2e-altered'], old=['e2e']))),
        step(30, body=diffs(diff('add', 'eduPersonScopedAffiliation', [f'{a}@{scope}' for a in aff]))),
    ]


def trace_allowed():
    return trace(common_steps('staff') + [
        step(40, body=diffs(diff('add', 'displayName', ['Sam Staff']))),
        step(50, 'pre'),
        step(55, body=diffs(diff('add', 'eduPersonPrincipalName', ['staff']))),
        step(60, body=diffs(diff('add', 'eduPersonTargetedID', ['a1b2c3d4e5f6']))),
        step(61, body=diffs(diff('chg', 'eduPersonTargetedID', ['9f8e7d6c5b4a'], old=['a1b2c3d4e5f6']))),
        step(70, tag=badge('ok', 'Permitido')),
        step(75, body=diffs(diff('del', 'givenName', ['Sam']), diff('del', 'sn', ['Staff']), diff('del', 'employeeNumber', ['1042']),
                            diff('del', 'sandboxMarker', ['e2e-altered']), diff('del', 'eduPersonPrincipalName', ['staff']))),
        step(80, body=diffs(diff('chg', 'mail', ['staff@example.org'], old=['Staff@example.org']))),
        step(90, 'skip'), step(95, 'skip'),
    ], 4)


def trace_denied():
    return trace(common_steps('student') + [
        step(40, body=diffs(diff('add', 'displayName', ['Sky Student']))),
        step(50, 'pre'),
        step(55, body=diffs(diff('add', 'eduPersonPrincipalName', ['student']))),
        step(60, body=diffs(diff('add', 'eduPersonTargetedID', ['77aa01bc23de']))),
        step(61, body=diffs(diff('chg', 'eduPersonTargetedID', ['c4d5e6f7a8b9'], old=['77aa01bc23de']))),
        step(70, 'err', tag=badge('err', 'Denegado'),
             body=f'<p class="urt-pre">{attr("eduPersonAffiliation")} {val("member")} {val("student")}</p>'),
        step(75, 'notrun'), step(80, 'notrun'), step(90, 'notrun'), step(95, 'notrun'),
    ], 6)


def trace_failed():
    received = diffs(diff('same', 'mail', ['guest@example.net']), diff('same', 'eduPersonAffiliation', ['affiliate']),
                     diff('same', 'sandboxMarker', ['e2e-altered']), diff('same', 'eduPersonScopedAffiliation', ['affiliate@example.net']))
    return trace(common_steps('guest') + [
        step(40, 'err', tag=badge('err', 'Falla'),
             body=f'<p class="urt-note urt-note--err"><code>HrFullName: missing attribute "uid"</code></p>'
                  f'<details class="urt-fold"><summary>Atributos recibidos</summary>{received}</details>'),
    ] + [step(p, 'notrun') for p in (50, 55, 60, 61)] + [step(p, 'notrun') for p in (70, 75, 80, 90, 95)], 10)


def verdict(tone, icon, title, text='', extra='', action=''):
    extra_html = f'<div class="urt-verdict-extra">{extra}</div>' if extra else ''
    return (f'<div class="urt-verdict urt-verdict--{tone}" role="status"><span class="urt-verdict-icon" aria-hidden="true">{icon}</span>'
            f'<div class="urt-verdict-text"><strong class="urt-verdict-title">{title}</strong> {text}</div>{action}{extra_html}</div>')


def step_link(prio, scope=''):
    return f'<a href="#urt-step-{prio}" data-urt-step="{prio}">{e(FILTERS[prio][0])}</a>'


def result_allowed():
    released = diffs(
        diff('add', 'schacHomeOrganization', ['example.org'], by=5),
        diff('same', 'uid', ['staff']),
        diff('chg', 'mail', ['staff@example.org'], old=['Staff@example.org'], by=80),
        diff('same', 'eduPersonAffiliation', ['member', 'staff']),
        diff('add', 'displayName', ['Sam Staff'], by=40),
        diff('add', 'eduPersonScopedAffiliation', ['member@example.org', 'staff@example.org'], by=30),
        diff('add', 'eduPersonTargetedID', ['9f8e7d6c5b4a'], by=61),
        removed(75, ('givenName', ['Sam']), ('sn', ['Staff']), ('employeeNumber', ['1042']),
                ('sandboxMarker', ['e2e-altered']), ('eduPersonPrincipalName', ['staff'])),
    )
    saml_rows = ''.join(f'<tr><td>{attr(n)}</td><td>string</td><td><span class="urt-vals">{vals(v)}</span></td></tr>' for n, v in [
        ('schacHomeOrganization', ['example.org']), ('uid', ['staff']), ('mail', ['staff@example.org']), ('eduPersonAffiliation', ['member', 'staff']),
        ('displayName', ['Sam Staff']), ('eduPersonScopedAffiliation', ['member@example.org', 'staff@example.org']),
        ('eduPersonTargetedID', ['9f8e7d6c5b4a'])])
    saml = ('<p class="urt-caption">NameFormat <code>urn:oasis:names:tc:SAML:2.0:attrname-format:uri</code></p>'
            '<div class="urt-scroll"><table class="urt-table"><thead><tr><th scope="col">Nombre</th><th scope="col">Codificación</th>'
            f'<th scope="col">Valores</th></tr></thead><tbody>{saml_rows}</tbody></table></div>')
    skipped = '<button type="button" class="urt-badge urt-badge--off urt-badge--btn" data-urt-show-skipped="1">2 omitidos</button>'
    return f"""<section data-urt-result="allowed">
{verdict('ok', '✓', 'Acceso permitido', f'<span>7 atributos</span> {tally(4, 1, 5)} {skipped}',
         action='<button type="submit" form="urt-sim-form" name="download" value="1" class="urt-btn urt-btn--quiet">Descargar caso</button>')}
{result_tabs('urt-r', [('released', 'Enviados', '7', released), ('saml', 'Aserción SAML', '', saml), ('trace', 'Traza', '', trace_allowed())])}
</section>"""


def filter_result(fid, hidden=True):
    """One filter run on the staff fixture: same verdict row and tabs, the trace has a single step."""
    changes = {
        5: [('add', 'schacHomeOrganization', ['example.org'], None)],
        20: [('add', 'sandboxMarker', ['e2e'], None)],
        30: [('add', 'eduPersonScopedAffiliation', ['member@example.org', 'staff@example.org'], None)],
        40: [('add', 'displayName', ['Sam Staff'], None)],
        55: [('add', 'eduPersonPrincipalName', ['staff'], None)],
        60: [('add', 'eduPersonTargetedID', ['a1b2c3d4e5f6'], None)],
        61: [('add', 'eduPersonTargetedID', ['9f8e7d6c5b4a'], None)],
        75: [('del', 'givenName', ['Sam'], None), ('del', 'sn', ['Staff'], None), ('del', 'employeeNumber', ['1042'], None)],
        80: [('chg', 'mail', ['staff@example.org'], ['Staff@example.org'])],
    }.get(fid, [])
    status = {50: 'pre', 90: 'skip', 95: 'skip'}.get(fid, '' if changes else 'same')
    touched = {name: (kind, values, old) for kind, name, values, old in changes}
    items = []
    for name, values in FIXTURES['staff'].items():
        kind, new, old = touched.pop(name, ('same', values, None))
        if kind != 'del':
            items.append(diff(kind, name, new, old=old, by=fid if kind != 'same' else None))
    items += [diff(kind, name, new, old=old, by=fid) for name, (kind, new, old) in touched.items()]
    gone = [(n, v) for k, n, v, _ in changes if k == 'del']
    if gone:
        items.append(removed(fid, *gone))
    count = lambda k: sum(1 for c in changes if c[0] == k)
    sent = len(FIXTURES['staff']) + count('add') - count('del')
    tag = badge('ok', 'Permitido') if fid == 70 else None
    one_step = step(fid, status, diffs(*[diff(k, n, v, old=o) for k, n, v, o in changes]) if changes else '', tag)
    one_step = one_step.replace(f'id="urt-step-{fid}"', f'id="urt-fstep-{fid}"').replace(' data-urt-quiet="1"', '')
    title, tone, icon = (('Acceso permitido', 'ok', '✓') if fid == 70 else ('No ejecutado', 'off', '–') if status in ('pre', 'skip')
                         else ('Filtro ejecutado', 'ok', '✓'))
    return f"""<section data-urt-fresult="{fid}"{' hidden="hidden"' if hidden else ''} data-urt-result="f{fid}">
{verdict(tone, icon, title, f'<span>{sent} atributos</span> {tally(count("add"), count("chg"), count("del"))}')}
{result_tabs(f'urt-f{fid}', [('released', 'Atributos', str(sent), diffs(*items).replace('href="#urt-step-', 'href="#urt-fstep-')), ('trace', 'Traza', '', trace([one_step]))])}
</section>"""


def result_denied():
    blamed = f'<p class="urt-pre">{attr("eduPersonAffiliation")} {val("member")} {val("student")}</p>'
    return f'''<section data-urt-result="denied" hidden="hidden">
{verdict('err', '✕', 'Acceso denegado', f'<span>· por {step_link(70)}</span>', extra=blamed)}
<div class="urt-panel"><h3 class="urt-panel-title">Traza</h3>{trace_denied()}</div>
</section>'''


def result_failed():
    return f'''<section data-urt-result="failed" hidden="hidden">
{verdict('err', '✕', 'La cadena falla', f'<span>· en {step_link(40)}</span>',
         extra='<p class="urt-pre"><code class="urt-val">HrFullName: missing attribute "uid"</code></p>')}
<div class="urt-panel"><h3 class="urt-panel-title">Traza</h3>{trace_failed()}</div>
</section>'''


def failed_card(fid):
    """A filter that fails to load, as the same card the Rules tab shows; the whole card links to it."""
    _, name, cls, origin, _, _, _, error = next(c for c in CONFIGS if c[0] == fid)
    title = e(name) if name else e(cls)
    return f"""<article class="urt-card urt-card--err urt-o-{origin}">
<span class="urt-prio" title="Prioridad">{fid}</span>
<div class="urt-card-id"><div class="urt-card-head"><h3 class="urt-card-title{'' if name else ' urt-card-title--class'}"><a class="urt-card-link" href="#urt-f{fid}" data-urt-goto="rules">{title}</a></h3>{badge('err', 'No carga')}</div>
<p class="urt-meta">{origin_html(origin, cls if name else '')}</p></div>
<div class="urt-card-cfg"><p class="urt-note urt-note--err"><code>{e(error)}</code></p></div>
</article>"""


def result_unbuilt():
    return f"""<section data-urt-result="unbuilt" hidden="hidden">
{verdict('err', '✕', 'No se puede construir la cadena')}
{failed_card(72)}
</section>"""


# ---- Form pieces ----

def rows(prefix, user, dc):
    data = FIXTURES[user]
    out = []
    for i, (name, values) in enumerate(data.items()):
        v_attr = '' if dc else f' value="{e(name)}"'
        text = '' if dc else e('\n'.join(values))
        out.append(f'''<li class="urt-row">
<input class="urt-input urt-input--mono" type="text" id="{prefix}-{i}-name" name="attributes[{i}][name]" data-urt-name="1" list="urt-known" aria-label="Atributo" placeholder="atributo"{v_attr}>
<textarea class="urt-textarea" id="{prefix}-{i}-values" name="attributes[{i}][values]" data-urt-values="1" rows="{1 if dc else len(values)}" aria-label="Valores, uno por línea" placeholder="valor">{text}</textarea>
<button type="button" class="urt-btn urt-btn--icon" data-urt-remove-row="1" aria-label="Quitar atributo" title="Quitar">✕</button>
</li>''')
    return f'<ul class="urt-rows" data-urt-rows="{prefix}">{"".join(out)}</ul>'


def fixtures(active, with_state):
    chips = ''.join(
        f'<li><button type="button" class="urt-chip urt-chip--plain" aria-pressed="{"true" if name == active else "false"}" '
        f'data-urt-fixture="{e(json.dumps(data, ensure_ascii=False))}"'
        f'{f" data-urt-demo-state=\"{FIXTURE_STATE[name]}\"" if with_state else ""}>{name}</button></li>'
        for name, data in FIXTURES.items())
    return f'<div class="urt-field"><span class="urt-field-label" id="{{id}}">Usuario de ejemplo</span><ul class="urt-chips" aria-labelledby="{{id}}">{chips}</ul></div>'


def attributes_block(prefix, user, dc, with_state):
    return f'''{fixtures(user, with_state).replace('{id}', prefix + '-fx')}
<div class="urt-field"><span class="urt-field-label">Atributos</span>
{rows(prefix, user, dc)}
<div><button type="button" class="urt-btn urt-btn--quiet" data-urt-add-row="1">+ Añadir atributo</button></div></div>
<details class="urt-fold"><summary>Pegar JSON / YAML</summary>
<div class="urt-field">
<textarea class="urt-textarea" id="{prefix}-paste" name="paste" rows="4" data-urt-paste="1" aria-label="Atributos en JSON o YAML" placeholder="uid: [staff]&#10;mail: [staff@example.org]"></textarea>
<p class="urt-note urt-note--err" data-urt-paste-error="1" role="alert" hidden="hidden">No es JSON ni YAML válido.</p>
<div><button type="button" class="urt-btn urt-btn--quiet" data-urt-paste-fill="1">Rellenar</button></div>
</div></details>'''


def need_sp():
    return ('<p class="urt-empty" data-urt-sp-only="none" data-urt-off="sp">'
            '<button type="button" class="urt-btn" data-urt-open-sp="1">Elegir SP</button></p>')


def sp_picker():
    opts = ''.join(
        f'<li><a class="urt-sp-opt" href="#" data-urt-sp-id="{sid}"{" aria-current=\"true\"" if sid == "nominas" else ""}>'
        f'<span class="urt-sp-name">{e(name)}</span><span class="urt-sp-entity">{e(entity)}</span></a></li>'
        for sid, name, entity in SPS)
    cur = SPS[1]
    return f'''<details class="urt-sp">
<summary class="urt-sp-current"><span class="urt-sp-label">SP</span>
<span class="urt-sp-text"><span class="urt-sp-name" data-urt-bind="sp-name">{e(cur[1])}</span><span class="urt-sp-entity" data-urt-bind="sp-entity">{e(cur[2])}</span></span></summary>
<div class="urt-sp-panel">
<input class="urt-input urt-sp-search" type="search" id="urt-spq" name="spq" aria-label="Buscar SP" placeholder="Buscar SP">
<ul class="urt-sp-list">{opts}</ul>
</div>
</details>'''


def body(dc):
    filter_opts = ''.join(
        f'<option value="{p}"{"" if dc or p != 80 else " selected"}>{p} · {e(n)}</option>'
        for p, (n, c, o) in FILTERS.items())
    known = ''.join(f'<option value="{a}"></option>' for a in KNOWN)
    chip = lambda group, value, label, n, pressed=False, tone='': (
        f'<li><button type="button" class="urt-chip{" urt-chip--" + tone if tone else ""}" data-urt-{group}="{value}" '
        f'aria-pressed="{"true" if pressed else "false"}"{"" if n else " data-urt-zero=\"1\""}>{label} <span class="urt-count">{n}</span></button></li>')
    return f'''<aside class="urt-demo" aria-label="Controles de la maqueta">
<span class="urt-demo-tag">Maqueta</span>
<span class="urt-demo-group">Reglas
<button type="button" data-urt-demo-sp="" aria-pressed="false"@@INIT:rules-none@@>Sin SP</button>
<button type="button" data-urt-demo-sp="nominas" aria-pressed="true">Con SP</button>
<button type="button" data-urt-demo-sp="biblioteca" aria-pressed="false"@@INIT:rules-broken@@>Filtro que no carga</button></span>
<span class="urt-demo-group">Simulación
<button type="button" data-urt-demo-result="empty" aria-pressed="false"@@INIT:sim-empty@@>Vacío</button>
<button type="button" data-urt-demo-result="allowed" aria-pressed="true"@@INIT:sim-allowed@@>Permitido</button>
<button type="button" data-urt-demo-result="denied" aria-pressed="false"@@INIT:sim-denied@@>Denegado</button>
<button type="button" data-urt-demo-result="failed" aria-pressed="false"@@INIT:sim-failed@@>Fallo</button>
<button type="button" data-urt-demo-result="unbuilt" aria-pressed="false"@@INIT:sim-unbuilt@@>No construible</button></span>
</aside>
<div class="urt-chrome">
<div class="urt-chrome-bar">SimpleSAMLphp · administración</div>
<ul class="urt-chrome-menu">
<li><a href="#">Configuración</a></li><li><a href="#">Probar</a></li><li><a href="#">Federación</a></li>
<li><a href="#">Cerrar sesión</a></li><li><a href="#" aria-current="page">Reglas authproc</a></li>
</ul>
</div>
<main class="urt-app" data-urt-sp="nominas" data-urt-demo="allowed" data-urt-unbuilt="biblioteca"@@START@@>
<header class="urt-head">
<h1 class="urt-title">Reglas authproc</h1>
{sp_picker()}
</header>

<div class="urt-tabs" role="tablist" aria-label="Secciones">
<a class="urt-tab" role="tab" id="urt-tab-rules" href="#urt-panel-rules" aria-controls="urt-panel-rules" aria-selected="true">Reglas <span class="urt-count" data-urt-bind="rules-total">15</span></a>
<a class="urt-tab" role="tab" id="urt-tab-sim" href="#urt-panel-sim" aria-controls="urt-panel-sim" aria-selected="false">Simulador</a>
<a class="urt-tab" role="tab" id="urt-tab-filter" href="#urt-panel-filter" aria-controls="urt-panel-filter" aria-selected="false">Probar un filtro</a>
</div>

<section role="tabpanel" id="urt-panel-rules" aria-labelledby="urt-tab-rules">
<form class="urt-toolbar" method="get" role="search">
<ul class="urt-chips" aria-label="Origen">
{chip('origin', '', 'Todos', 15, True)}
{chip('origin', 'config', 'config.php', 6)}
{chip('origin', 'idp', 'IdP', 5)}
{chip('origin', 'sp', 'SP', 4)}
</ul>
<ul class="urt-chips" aria-label="Avisos">
{chip('flag', 'warn', 'Con avisos', 1)}
</ul>
<div class="urt-search">
<input class="urt-input" type="search" id="urt-q" name="q" aria-label="Buscar filtros" placeholder="Buscar filtros">
<span class="urt-search-count" data-urt-bind="rules-shown" aria-live="polite">15/15</span>
</div>
</form>
<ol class="urt-list">{cards()}
</ol>
<p class="urt-empty" id="urt-rules-empty" hidden="hidden">Ningún filtro coincide.</p>
</section>

<section role="tabpanel" id="urt-panel-sim" aria-labelledby="urt-tab-sim" hidden="hidden">
{need_sp()}
<div class="urt-sim" data-urt-sp-only="*">
<form class="urt-panel" id="urt-sim-form" method="post">
<h2 class="urt-panel-title">Entrada</h2>
{attributes_block('urt-sim-a', 'staff', dc, True)}
<div class="urt-form-foot">
<button type="submit" class="urt-btn urt-btn--primary">Simular</button>
</div>
</form>
<div class="urt-result" id="urt-sim-result" aria-live="polite">
<h2 class="urt-sr">Resultado</h2>
<p class="urt-stale">Entrada modificada</p>
<p class="urt-empty" data-urt-result="empty" hidden="hidden">Sin simulación todavía.</p>
{result_allowed()}
{result_denied()}
{result_failed()}
{result_unbuilt()}
</div>
</div>
</section>

<section role="tabpanel" id="urt-panel-filter" aria-labelledby="urt-tab-filter" hidden="hidden">
{need_sp()}
<div class="urt-sim" data-urt-sp-only="*">
<form class="urt-panel" id="urt-filter-form" method="post">
<h2 class="urt-panel-title">Entrada</h2>
<div class="urt-field"><label for="urt-filter">Filtro</label>
<select class="urt-select" id="urt-filter" name="filter" data-urt-value="80">{filter_opts}</select></div>
<details class="urt-fold"><summary>Pegar un filtro (JSON / YAML)</summary>
<textarea class="urt-textarea" id="urt-filter-config" name="config" rows="5" aria-label="Filtro en JSON o YAML" placeholder="class: core:AttributeAdd&#10;sandboxMarker: [e2e]"></textarea>
</details>
{attributes_block('urt-flt-a', 'staff', dc, False)}
<div class="urt-form-foot">
<button type="submit" class="urt-btn urt-btn--primary">Probar</button>
</div>
</form>
<div class="urt-result" id="urt-filter-result" aria-live="polite">
<h2 class="urt-sr">Resultado</h2>
<p class="urt-stale">Entrada modificada</p>
<p class="urt-empty" data-urt-fresult="empty" hidden="hidden">Sin prueba todavía.</p>
{''.join(filter_result(f, f != 80) for f in FILTERS)}
<section data-urt-fresult="72" hidden="hidden">
{verdict('err', '✕', 'El filtro no carga')}
{failed_card(72)}
</section>
</div>
</div>
</section>
<datalist id="urt-known">{known}</datalist>
</main>'''


VARIANTS = {
    'Main': ('', '', 'Reglas con SP', 2000),
    'Reglas-sin-SP': ('rules-none', '', 'Reglas sin SP', 1900),
    'Reglas-filtro-que-no-carga': ('rules-broken', '', 'Reglas: filtro que no carga', 2050),
    'Simulador-permitido': ('sim-allowed', '', 'Simulador: permitido', 900),
    'Simulador-denegado': ('sim-denied', '', 'Simulador: denegado', 1000),
    'Simulador-fallo': ('sim-failed', '', 'Simulador: la cadena falla', 900),
    'Simulador-no-construible': ('sim-unbuilt', '', 'Simulador: cadena no construible', 800),
    'Probar-un-filtro': ('', 'filter', 'Probar un filtro', 800),
}


def render(dc, init='', start=''):
    html = body(dc)
    for key in ('rules-none', 'rules-broken', 'sim-empty', 'sim-allowed', 'sim-denied', 'sim-failed', 'sim-unbuilt'):
        html = html.replace(f'@@INIT:{key}@@', ' data-urt-initial="1"' if key == init else '')
    return html.replace('@@START@@', f' data-urt-start-tab="{start}"' if start else '')


def main():
    (HERE / 'index.html').write_text(f'''<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ucoreleasetest — mockup de la nueva UI</title>
<link rel="stylesheet" href="css/ucoreleasetest.css">
<script src="js/ucoreleasetest.js" defer></script>
</head>
<body class="urt-page">
{render(False)}
</body>
</html>
''', encoding='utf-8')

    if len(sys.argv) < 2:
        return
    project = Path(sys.argv[1]) / 'project'
    (project / 'css').mkdir(parents=True, exist_ok=True)
    (project / 'js').mkdir(parents=True, exist_ok=True)
    shutil.copy(HERE / 'css/ucoreleasetest.css', project / 'css/ucoreleasetest.css')
    shutil.copy(HERE / 'js/ucoreleasetest.js', project / 'js/ucoreleasetest.js')
    boards, order, x = {}, [], 0
    for name, (init, start, title, h) in VARIANTS.items():
        path = f'{name}.dc.html'
        props = json.dumps({'$preview': {'width': 1280, 'height': h}})
        (project / path).write_text(f'''<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>{title}</title>
<script src="./support.js"></script>
<link rel="stylesheet" href="./css/ucoreleasetest.css">
<script src="./js/ucoreleasetest.js"></script>
</head>
<body>
<x-dc>
<helmet>
<style>
body{{margin:0;background:#f4f5f8}}
</style>
</helmet>
<div class="urt-page">
{render(True, init, start)}
</div>
</x-dc>
<script type="text/x-dc" data-dc-script data-props='{props}'>
class Component extends DCLogic {{
renderVals() {{
return {{}};
}}
}}
</script>
</body>
</html>
''', encoding='utf-8')
        boards[path] = {'x': x, 'y': 0, 'w': 1280, 'h': h, 'title': title, 'expand': 'fill', 'is_interactive': True}
        order.append(path)
        x += 1360
    (project / 'canvas.json').write_text(json.dumps({
        'v': 3, 'createdOnFiles': {'v': 1, 'at': '2026-12-06T12:00:00Z'},
        'title': 'ucoreleasetest — mockup de la nueva UI', 'launch': {'view': 'canvas'}, 'pages': [],
        'boards': boards, 'order': order, 'notes': {}, 'designSystems': [],
    }, ensure_ascii=False, indent=1), encoding='utf-8')


if __name__ == '__main__':
    main()
