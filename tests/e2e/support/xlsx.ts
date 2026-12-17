import { inflateRawSync } from 'node:zlib';

/**
 * Reads the sheet names of an .xlsx file. An .xlsx file is a zip archive; this walks its central directory to find
 * xl/workbook.xml, so the tests need no spreadsheet library.
 */
export function sheetNames(xlsx: Buffer): string[] {
    const workbook = readEntry(xlsx, 'xl/workbook.xml').toString('utf8');
    return [...workbook.matchAll(/<sheet\b[^>]*\bname="([^"]*)"/g)].map((match) => decodeXml(match[1]));
}

/** The workbook's shared strings: every text cell's value. */
export function sharedStrings(xlsx: Buffer): string[] {
    const xml = readEntry(xlsx, 'xl/sharedStrings.xml').toString('utf8');
    return [...xml.matchAll(/<t\b[^>]*>([^<]*)<\/t>/g)].map((match) => decodeXml(match[1]));
}

function readEntry(zip: Buffer, name: string): Buffer {
    const end = zip.lastIndexOf(Buffer.from([0x50, 0x4b, 0x05, 0x06]));
    if (end < 0) throw new Error('not a zip archive');
    const entries = zip.readUInt16LE(end + 10);
    let offset = zip.readUInt32LE(end + 16);

    for (let i = 0; i < entries; i++) {
        const method = zip.readUInt16LE(offset + 10);
        const compressedSize = zip.readUInt32LE(offset + 20);
        const nameLength = zip.readUInt16LE(offset + 28);
        const extraLength = zip.readUInt16LE(offset + 30);
        const commentLength = zip.readUInt16LE(offset + 32);
        const localHeader = zip.readUInt32LE(offset + 42);
        const entryName = zip.toString('utf8', offset + 46, offset + 46 + nameLength);

        if (entryName === name) {
            const dataStart = localHeader + 30 + zip.readUInt16LE(localHeader + 26) + zip.readUInt16LE(localHeader + 28);
            const data = zip.subarray(dataStart, dataStart + compressedSize);
            return method === 0 ? data : inflateRawSync(data);
        }
        offset += 46 + nameLength + extraLength + commentLength;
    }
    throw new Error(`${name} is not in the archive`);
}

function decodeXml(text: string): string {
    return text.replace(/&quot;/g, '"').replace(/&apos;/g, "'").replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&');
}
