#!/usr/bin/env python3
"""Build docs/guide/index.html, the website's user guide page, from docs/USER-GUIDE.md.

Run after changing the guide (or the website version):
    pip install markdown && python3 bin/build-guide-page.py
The Markdown stays the source (it is what GitHub and GitLab show); the page is
generated and committed. The look lives in bin/guide-page-template.html, and the
version comes from <html data-version> in docs/index.html.
"""
import html
import pathlib
import re
import struct

import markdown

ROOT = pathlib.Path(__file__).resolve().parent.parent
DOCS = ROOT / 'docs'
REPO = 'https://github.com/qrussell/family-notebook/blob/main/'

# The header menu groups the chapters, so it stays short. Each group is a
# <section id> that the menu links to (chapter numbers from USER-GUIDE.md).
PARTS = [
    ('start', 'Getting started', range(1, 4)),
    ('sharing', 'Workspaces and people', range(4, 6)),
    ('notes', 'Notes and blocks', range(6, 9)),
    ('extras', 'Templates and more', range(9, 12)),
    ('admin', 'Administration', range(12, 15)),
]


def main():
    md = (DOCS / 'USER-GUIDE.md').read_text(encoding='utf-8')
    # The page has its own h1, intro and contents list.
    md = re.sub(r'\A# .*?\n(?=## 1\. )', '', md, flags=re.S)
    chapters = re.split(r'(?m)^(?=## \d+\. )', md)
    chapters = [c for c in chapters if c.strip()]

    toc, body = [], []
    for key, label, nums in PARTS:
        part = []
        for n in nums:
            text = chapters[n - 1]
            assert text.startswith('## %d. ' % n), 'chapter %d not found' % n
            part.append(render(text))
            title = text.split('\n', 1)[0][3:].split('. ', 1)[1]
            toc.append('        <li><a href="#%s">%s</a></li>' % (slug(text.split('\n', 1)[0][3:]), html.escape(title)))
        body.append('      <section id="%s" class="fn-part" aria-label="%s">\n%s\n      </section>' % (key, html.escape(label), '\n'.join(part)))
    assert len(chapters) == sum(len(p[2]) for p in PARTS), 'USER-GUIDE.md has chapters the page does not list'

    nav = '\n'.join([
        '    <a href="#start">Start</a>',
        '    <a href="#sharing">Sharing</a>',
        '    <a href="#notes">Notes</a>',
        '    <a href="#extras">More</a>',
        '    <a href="#admin">Admin</a>',
    ])
    index = (DOCS / 'index.html').read_text(encoding='utf-8')
    version = re.search(r'<html[^>]*data-version="([^"]+)"', index).group(1)

    page = (ROOT / 'bin' / 'guide-page-template.html').read_text(encoding='utf-8')
    page = page.replace('{{NAV}}', nav).replace('{{TOC}}', '\n'.join(toc)).replace('{{BODY}}', '\n'.join(body))
    page = page.replace('{{VERSION}}', version)
    out = DOCS / 'guide' / 'index.html'
    out.parent.mkdir(exist_ok=True)
    out.write_text(page, encoding='utf-8')
    print('wrote', out.relative_to(ROOT))


def slug(title):
    # Same ids as GitHub's, so the guide's own #links keep working.
    s = re.sub(r'[^\w\- ]', '', title.lower()).strip()
    return re.sub(r' ', '-', s)


def render(text):
    h = markdown.markdown(text, extensions=['tables', 'fenced_code', 'toc'],
                          extension_configs={'toc': {'slugify': lambda v, sep: slug(v)}})

    def link(m):
        href = m.group(1)
        if href.startswith(('http', '#', 'mailto:')):
            return m.group(0)
        if href.startswith('../'):  # readme.md, CHANGELOG.md ... in the repository
            return 'href="%s%s" target="_top"' % (REPO, href[3:])
        return 'href="%s%s" target="_top"' % (REPO + 'docs/', href)

    h = re.sub(r'href="([^"]+)"', link, h)
    h = re.sub(r'href="(https?://[^"]+)"(?! target)', r'href="\1" target="_top"', h)
    h = re.sub(r'<img [^>]*>', sized, h)
    h = re.sub(r'src="images/', 'src="../images/', h)
    h = re.sub(r'<img (?![^>]*loading)', '<img loading="lazy" ', h)
    h = h.replace('<table>', '<div class="fn-scroll"><table>').replace('</table>', '</table></div>')
    return h


def sized(m):
    # Give every screenshot its width and height, so the page doesn't jump while
    # lazy images load and links to a chapter land on it.
    tag = m.group(0)
    src = re.search(r'src="images/([^"]+\.png)"', tag)
    if not src or 'height=' in tag:
        return tag
    with open(DOCS / 'images' / src.group(1), 'rb') as f:
        w, h = struct.unpack('>II', f.read(24)[16:24])
    shown = re.search(r'width="(\d+)"', tag)
    if shown:
        sw = int(shown.group(1))
        return tag.replace('width="%d"' % sw, 'width="%d" height="%d"' % (sw, round(h * sw / w)))
    return tag.replace('<img ', '<img width="%d" height="%d" ' % (w // 2, h // 2), 1)


if __name__ == '__main__':
    main()
