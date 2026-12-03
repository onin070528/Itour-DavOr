/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Turns a QR sign, exactly as displayed, into a PNG for the QR Codes page download.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

const OUTPUT_WIDTH = 1800;

/**
 * Redraws the sign on a canvas from the positions and styles the browser
 * already computed, so the image matches the screen without a new package.
 */
export async function createSignImage(sign) {
    await document.fonts.ready;

    const origin = sign.getBoundingClientRect();
    const scale = OUTPUT_WIDTH / origin.width;
    const canvas = document.createElement('canvas');
    canvas.width = OUTPUT_WIDTH;
    canvas.height = Math.round(origin.height * scale);

    const context = canvas.getContext('2d');
    context.scale(scale, scale);
    context.fillStyle = '#ffffff';
    context.fillRect(0, 0, origin.width, origin.height);

    await drawElement(context, sign, origin);

    return new Promise((resolve) => canvas.toBlob(resolve, 'image/png'));
}

function relativeBox(rect, origin) {
    return { x: rect.left - origin.left, y: rect.top - origin.top, width: rect.width, height: rect.height };
}

async function drawElement(context, element, origin) {
    const style = getComputedStyle(element);
    const box = relativeBox(element.getBoundingClientRect(), origin);

    if (element.tagName.toLowerCase() === 'svg') {
        const source = new XMLSerializer().serializeToString(element);
        const image = new Image();
        image.src = `data:image/svg+xml;charset=utf-8,${encodeURIComponent(source)}`;
        await image.decode();
        context.drawImage(image, box.x, box.y, box.width, box.height);

        return;
    }

    if (element.tagName === 'IMG') {
        await element.decode();
        context.drawImage(element, box.x, box.y, box.width, box.height);

        return;
    }

    drawBox(context, style, box);
    drawIcon(context, element, box);

    for (const child of element.childNodes) {
        if (child.nodeType === Node.ELEMENT_NODE) {
            await drawElement(context, child, origin);
        } else if (child.nodeType === Node.TEXT_NODE) {
            drawText(context, child, style, origin);
        }
    }
}

/** Background and border. A border is either on all sides or only on top. */
function drawBox(context, style, box) {
    const radius = parseFloat(style.borderTopLeftRadius) || 0;

    context.beginPath();
    context.roundRect(box.x, box.y, box.width, box.height, radius);
    context.fillStyle = style.backgroundColor;
    context.fill();

    const borderWidth = parseFloat(style.borderTopWidth) || 0;

    if (borderWidth === 0) return;

    const inset = borderWidth / 2;
    context.lineWidth = borderWidth;
    context.strokeStyle = style.borderTopColor;
    context.beginPath();

    if (parseFloat(style.borderLeftWidth) > 0) {
        context.roundRect(box.x + inset, box.y + inset, box.width - borderWidth, box.height - borderWidth, Math.max(0, radius - inset));
    } else {
        context.moveTo(box.x, box.y + inset);
        context.lineTo(box.x + box.width, box.y + inset);
    }

    context.stroke();
}

/** Icon-font glyphs (<i class="ti ...">) live in the ::before pseudo-element. */
function drawIcon(context, element, box) {
    if (element.tagName !== 'I') return;

    const style = getComputedStyle(element, '::before');
    const glyph = style.content.replace(/^["']|["']$/g, '');

    if (glyph === '' || glyph === 'none') return;

    context.font = `${style.fontWeight} ${style.fontSize} ${style.fontFamily}`;
    context.fillStyle = style.color;
    context.textAlign = 'center';
    context.textBaseline = 'middle';
    context.fillText(glyph, box.x + box.width / 2, box.y + box.height / 2);
}

/** Draws a text node line by line, wrapped where the browser wrapped it. */
function drawText(context, node, style, origin) {
    const range = document.createRange();
    const lines = [];

    for (let index = 0; index < node.length; index++) {
        range.setStart(node, index);
        range.setEnd(node, index + 1);

        const rect = range.getClientRects()[0];

        if (!rect || rect.width === 0) continue;

        const character = /\s/.test(node.data[index]) ? ' ' : node.data[index];
        const line = lines[lines.length - 1];

        if (line && Math.abs(line.rect.top - rect.top) < rect.height / 2) {
            line.text += character;
        } else if (character !== ' ') {
            lines.push({ text: character, rect });
        }
    }

    context.font = `${style.fontWeight} ${style.fontSize} ${style.fontFamily}`;
    context.letterSpacing = style.letterSpacing === 'normal' ? '0px' : style.letterSpacing;
    context.fillStyle = style.color;
    context.textAlign = 'left';
    context.textBaseline = 'middle';

    for (const line of lines) {
        const box = relativeBox(line.rect, origin);
        const text = style.textTransform === 'uppercase' ? line.text.toUpperCase() : line.text;

        context.fillText(text.trimEnd(), box.x, box.y + box.height / 2);
    }
}
