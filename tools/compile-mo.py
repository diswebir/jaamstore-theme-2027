"""Compile a UTF-8 gettext .po file into a GNU .mo (v0, little-endian) file using only stdlib."""
import ast
import re
import struct
import sys
from pathlib import Path


def unquote(literal: str) -> str:
    return ast.literal_eval(literal)


def parse_po(path: Path) -> dict[bytes, bytes]:
    lines = path.read_text(encoding='utf-8').splitlines()
    entries: dict[bytes, bytes] = {}
    state = None
    msgid: list[str] = []
    msgid_plural: list[str] | None = None
    msgstr: dict[int, list[str]] = {}
    current_idx = 0
    fuzzy = False

    def flush() -> None:
        nonlocal state, msgid, msgid_plural, msgstr, current_idx, fuzzy
        if state is None:
            return
        if not fuzzy and msgstr:
            key = ''.join(msgid).encode('utf-8')
            if msgid_plural is not None:
                key += b'\x00' + ''.join(msgid_plural).encode('utf-8')
                max_idx = max(msgstr)
                val = b'\x00'.join(''.join(msgstr.get(i, [])).encode('utf-8') for i in range(max_idx + 1))
                entries[key] = val
            else:
                text = ''.join(msgstr.get(0, []))
                if key == b'' or text != '':
                    entries[key] = text.encode('utf-8')
        state = None
        msgid = []
        msgid_plural = None
        msgstr = {}
        current_idx = 0
        fuzzy = False

    for raw in lines:
        line = raw.strip()
        if not line:
            flush()
            continue
        if line.startswith('#,'):
            if 'fuzzy' in [part.strip() for part in line[2:].split(',')]:
                fuzzy = True
            continue
        if line.startswith('#'):
            continue
        if line.startswith('msgid_plural '):
            msgid_plural = [unquote(line[len('msgid_plural '):].strip())]
            state = 'msgid_plural'
            continue
        if line.startswith('msgid '):
            flush()
            msgid = [unquote(line[len('msgid '):].strip())]
            state = 'msgid'
            continue
        plural_match = re.match(r'^msgstr\[(\d+)]\s+(".*")$', line)
        if plural_match:
            current_idx = int(plural_match.group(1))
            msgstr[current_idx] = [unquote(plural_match.group(2))]
            state = 'msgstr'
            continue
        if line.startswith('msgstr '):
            current_idx = 0
            msgstr[0] = [unquote(line[len('msgstr '):].strip())]
            state = 'msgstr'
            continue
        if line.startswith('"') and line.endswith('"'):
            piece = unquote(line)
            if state == 'msgid':
                msgid.append(piece)
            elif state == 'msgid_plural' and msgid_plural is not None:
                msgid_plural.append(piece)
            elif state == 'msgstr':
                msgstr[current_idx].append(piece)
            else:
                raise ValueError(f'Unexpected string continuation: {line}')
            continue
        raise ValueError(f'Unsupported PO line: {raw}')

    flush()
    return entries


def write_mo(entries: dict[bytes, bytes], path: Path) -> None:
    keys = sorted(entries.keys())
    n = len(keys)
    ids_table = 28
    strs_table = ids_table + n * 8
    hash_offset = strs_table + n * 8
    data_offset = hash_offset

    offsets: list[tuple[int, int, int, int]] = []
    id_blob = bytearray()
    str_blob = bytearray()
    for key in keys:
        val = entries[key]
        offsets.append((len(key), data_offset + len(id_blob), len(val), 0))
        id_blob.extend(key)
        id_blob.append(0)
    str_base = data_offset + len(id_blob)
    resolved: list[tuple[int, int, int, int]] = []
    for key, (klen, koff, vlen, _) in zip(keys, offsets):
        val = entries[key]
        resolved.append((klen, koff, vlen, str_base + len(str_blob)))
        str_blob.extend(val)
        str_blob.append(0)

    out = bytearray()
    out.extend(struct.pack('<7I', 0x950412DE, 0, n, ids_table, strs_table, 0, hash_offset))
    for klen, koff, _, _ in resolved:
        out.extend(struct.pack('<2I', klen, koff))
    for _, _, vlen, voff in resolved:
        out.extend(struct.pack('<2I', vlen, voff))
    out.extend(id_blob)
    out.extend(str_blob)
    path.write_bytes(out)


def main() -> None:
    lang = Path(__file__).resolve().parents[1] / 'wp-content/themes/jaamstore/languages'
    po_path = Path(sys.argv[1]) if len(sys.argv) > 1 else lang / 'fa_IR.po'
    mo_path = Path(sys.argv[2]) if len(sys.argv) > 2 else lang / 'fa_IR.mo'
    entries = parse_po(po_path)
    write_mo(entries, mo_path)
    print(f'Compiled {len(entries)} entries to {mo_path}')


if __name__ == '__main__':
    main()
