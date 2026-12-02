"""Self-hosted fonts (v2.33.0): Inter and Space Grotesk as small Latin WOFF2 files in assets/fonts/.

Replaces Google Fonts, which held up the first paint (a stylesheet on another server, then the font files).
Run from the theme folder:  python _dev/build/fonts.py   (needs: pip install fonttools brotli)
"""
from pathlib import Path
from fontTools.ttLib import TTFont
from fontTools.varLib.instancer import instantiateVariableFont
from fontTools import subset

HERE = Path(__file__).parent
OUT = HERE.parent.parent / 'assets' / 'fonts'
# Google Fonts' "latin" range, plus arrows and the tick mark used in the copy.
LATIN = ('U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0304,U+0308,U+0329,'
         'U+2000-206F,U+20AC,U+2122,U+2190-2199,U+2212,U+2215,U+2713,U+2714,U+FEFF,U+FFFD')

def build(src, dest, axes):
    font = TTFont(HERE / 'fonts' / src)
    opts = subset.Options()
    opts.flavor = 'woff2'
    opts.layout_features = ['kern', 'liga', 'calt', 'ccmp', 'locl', 'mark', 'mkmk', 'tnum', 'case']
    opts.name_IDs = ['*']
    opts.notdef_outline = True
    s = subset.Subsetter(opts)
    s.populate(unicodes=subset.parse_unicodes(LATIN))
    s.subset(font)  # subset first: the instancer trips over glyphs the subset removes otherwise
    font = instantiateVariableFont(font, axes)
    font.flavor = 'woff2'
    font.save(OUT / dest)
    print(dest, (OUT / dest).stat().st_size, 'bytes')

OUT.mkdir(exist_ok=True)
build('Inter.ttf', 'inter.woff2', {'opsz': 14, 'wght': (400, 700)})
build('SpaceGrotesk.ttf', 'space-grotesk.woff2', {'wght': (500, 700)})
