/**
 * Clean, deterministic draw.io (.drawio XML) builder with unified B&W-friendly academic styling.
 * Font: Arial (>= 11pt), thin dark strokes (#111111), white/light-gray fills, orthogonal edges.
 */

export function escXml(str) {
  return String(str)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

export const STYLES = {
  // Flowchart shapes (standard ANSI/ISO notation)
  oval: 'ellipse;whiteSpace=wrap;html=1;fontFamily=Arial;fontSize=12;fontStyle=1;fontColor=#111111;strokeColor=#111111;strokeWidth=1.5;fillColor=#EBEBEB;',
  rect: 'rounded=0;whiteSpace=wrap;html=1;fontFamily=Arial;fontSize=12;fontColor=#111111;strokeColor=#111111;strokeWidth=1.3;fillColor=#FFFFFF;spacing=6;',
  rectGray: 'rounded=0;whiteSpace=wrap;html=1;fontFamily=Arial;fontSize=12;fontColor=#111111;strokeColor=#111111;strokeWidth=1.3;fillColor=#F4F4F4;spacing=6;',
  diamond: 'rhombus;whiteSpace=wrap;html=1;fontFamily=Arial;fontSize=11;fontStyle=1;fontColor=#111111;strokeColor=#111111;strokeWidth=1.3;fillColor=#F5F5F5;spacing=4;',
  io: 'shape=parallelogram;perimeter=parallelogramPerimeter;whiteSpace=wrap;html=1;fixedSize=1;size=16;fontFamily=Arial;fontSize=12;fontColor=#111111;strokeColor=#111111;strokeWidth=1.3;fillColor=#FFFFFF;spacing=6;',
  note: 'rounded=0;whiteSpace=wrap;html=1;dashed=1;dashPattern=5 4;fontFamily=Arial;fontSize=11;fontColor=#222222;strokeColor=#444444;strokeWidth=1.2;fillColor=#FAFAFA;spacing=6;',

  // DFD (Gane-Sarson notation)
  dfdEntity: 'rounded=0;whiteSpace=wrap;html=1;fontFamily=Arial;fontSize=12;fontStyle=1;fontColor=#111111;strokeColor=#111111;strokeWidth=1.6;fillColor=#EDEDED;spacing=6;',
  dfdProcessContainer: 'swimlane;whiteSpace=wrap;html=1;rounded=1;arcSize=12;startSize=26;fontFamily=Arial;fontSize=12;fontStyle=1;fontColor=#111111;strokeColor=#111111;strokeWidth=1.5;fillColor=#E6E6E6;swimlaneFillColor=#FFFFFF;collapsible=0;',
  dfdProcessBody: 'text;html=1;whiteSpace=wrap;align=center;verticalAlign=middle;fontFamily=Arial;fontSize=12;fontColor=#111111;strokeColor=none;fillColor=none;spacing=6;',
  dfdStoreContainer: 'rounded=0;whiteSpace=wrap;html=1;fontFamily=Arial;fontSize=11;fontColor=#111111;strokeColor=#111111;strokeWidth=1.4;fillColor=#FFFFFF;shape=partialRectangle;top=1;bottom=1;left=1;right=0;',
  dfdStoreId: 'rounded=0;whiteSpace=wrap;html=1;fontFamily=Arial;fontSize=11;fontStyle=1;fontColor=#111111;strokeColor=#111111;strokeWidth=1.4;fillColor=#EAEAEA;',

  // ERD (Crow's Foot)
  erdTable: 'swimlane;fontStyle=1;childLayout=stackLayout;horizontal=1;startSize=28;horizontalStack=0;resizeParent=1;resizeParentMax=0;resizeLast=0;collapsible=0;marginBottom=0;whiteSpace=wrap;html=1;fontFamily=Arial;fontSize=12;fontColor=#111111;strokeColor=#111111;strokeWidth=1.4;fillColor=#E8E8E8;swimlaneFillColor=#FFFFFF;',
  erdRow: 'text;strokeColor=none;fillColor=none;align=left;verticalAlign=middle;spacingLeft=6;spacingRight=6;overflow=hidden;rotatable=0;points=[[0,0.5],[1,0.5]];portConstraint=eastwest;fontFamily=Arial;fontSize=11;fontColor=#111111;html=1;',
  erdRowPk: 'text;strokeColor=none;fillColor=#F7F7F7;align=left;verticalAlign=middle;spacingLeft=6;spacingRight=6;overflow=hidden;rotatable=0;points=[[0,0.5],[1,0.5]];portConstraint=eastwest;fontFamily=Arial;fontSize=11;fontStyle=1;fontColor=#111111;html=1;',

  // UML Use Case
  umlBoundary: 'rounded=0;whiteSpace=wrap;html=1;verticalAlign=top;align=center;fontFamily=Arial;fontSize=13;fontStyle=1;fontColor=#111111;strokeColor=#111111;strokeWidth=1.6;fillColor=#FFFFFF;spacingTop=10;',
  umlActor: 'shape=umlActor;verticalLabelPosition=bottom;verticalAlign=top;html=1;outlineConnect=0;fontFamily=Arial;fontSize=12;fontStyle=1;fontColor=#111111;strokeColor=#111111;strokeWidth=1.5;fillColor=#FFFFFF;',
  umlUseCase: 'ellipse;whiteSpace=wrap;html=1;fontFamily=Arial;fontSize=11;fontColor=#111111;strokeColor=#111111;strokeWidth=1.3;fillColor=#F7F7F7;spacing=6;',

  // Connectors
  edgeOrtho: 'edgeStyle=orthogonalEdgeStyle;rounded=0;orthogonalLoop=1;jettySize=auto;html=1;strokeColor=#111111;strokeWidth=1.3;endArrow=classic;endFill=1;fontFamily=Arial;fontSize=11;fontColor=#111111;labelBackgroundColor=#FFFFFF;',
  edgeStraight: 'rounded=0;html=1;strokeColor=#111111;strokeWidth=1.2;endArrow=none;endFill=0;fontFamily=Arial;fontSize=11;fontColor=#111111;labelBackgroundColor=#FFFFFF;',
  edgeDashed: 'edgeStyle=orthogonalEdgeStyle;rounded=0;orthogonalLoop=1;jettySize=auto;html=1;dashed=1;dashPattern=5 4;strokeColor=#222222;strokeWidth=1.2;endArrow=open;endFill=0;fontFamily=Arial;fontSize=11;fontColor=#111111;labelBackgroundColor=#FFFFFF;',
  edgeCrowOneToMany: 'edgeStyle=orthogonalEdgeStyle;rounded=0;orthogonalLoop=1;jettySize=auto;html=1;strokeColor=#111111;strokeWidth=1.2;startArrow=ERmandOne;startFill=0;endArrow=ERzeroToMany;endFill=0;fontFamily=Arial;fontSize=11;fontColor=#111111;labelBackgroundColor=#FFFFFF;',
  edgeCrowOneToOne: 'edgeStyle=orthogonalEdgeStyle;rounded=0;orthogonalLoop=1;jettySize=auto;html=1;strokeColor=#111111;strokeWidth=1.2;startArrow=ERmandOne;startFill=0;endArrow=ERzeroToOne;endFill=0;fontFamily=Arial;fontSize=11;fontColor=#111111;labelBackgroundColor=#FFFFFF;',
  edgeCrowOptToMany: 'edgeStyle=orthogonalEdgeStyle;rounded=0;orthogonalLoop=1;jettySize=auto;html=1;strokeColor=#111111;strokeWidth=1.2;startArrow=ERzeroToOne;startFill=0;endArrow=ERzeroToMany;endFill=0;fontFamily=Arial;fontSize=11;fontColor=#111111;labelBackgroundColor=#FFFFFF;',
};

export class DiagramBuilder {
  constructor(name = 'Page-1', { pageWidth = 1400, pageHeight = 1000 } = {}) {
    this.name = name;
    this.pageWidth = pageWidth;
    this.pageHeight = pageHeight;
    this.cells = [];
    this.nextId = 2;
  }

  uid(prefix = 'n') {
    return `${prefix}_${this.nextId++}`;
  }

  vertex(id, value, x, y, w, h, style, parent = '1') {
    const cid = id || this.uid('v');
    this.cells.push(
      `        <mxCell id="${escXml(cid)}" value="${escXml(value)}" style="${escXml(style)}" vertex="1" parent="${escXml(parent)}">\n` +
      `          <mxGeometry x="${x}" y="${y}" width="${w}" height="${h}" as="geometry" />\n` +
      `        </mxCell>`
    );
    return cid;
  }

  /**
   * Adds an orthogonal or straight connector with optional anchor points and waypoints.
   */
  edge(source, target, label = '', opts = {}) {
    const cid = opts.id || this.uid('e');
    let style = opts.style || STYLES.edgeOrtho;
    const extra = [];
    if (opts.exitX !== undefined) extra.push(`exitX=${opts.exitX};exitY=${opts.exitY};exitDx=0;exitDy=0;`);
    if (opts.entryX !== undefined) extra.push(`entryX=${opts.entryX};entryY=${opts.entryY};entryDx=0;entryDy=0;`);
    if (opts.extraStyle) extra.push(opts.extraStyle);
    if (extra.length) style = `${style}${style.endsWith(';') ? '' : ';'}${extra.join('')}`;

    let geomInner = '';
    if (opts.points && opts.points.length > 0) {
      const pts = opts.points.map(([px, py]) => `              <mxPoint x="${px}" y="${py}" />`).join('\n');
      geomInner = `\n            <Array as="points">\n${pts}\n            </Array>\n          `;
    }

    const labelX = opts.labelX !== undefined ? ` x="${opts.labelX}"` : '';
    const labelY = opts.labelY !== undefined ? ` y="${opts.labelY}"` : '';

    if (opts.labelOffset && label) {
      this.cells.push(
        `        <mxCell id="${escXml(cid)}" value="" style="${escXml(style)}" edge="1" parent="1" source="${escXml(source)}" target="${escXml(target)}">\n` +
        `          <mxGeometry relative="1" as="geometry">${geomInner}</mxGeometry>\n` +
        `        </mxCell>`
      );
      const lid = `${cid}_lbl`;
      const [ox, oy] = opts.labelOffset;
      this.cells.push(
        `        <mxCell id="${escXml(lid)}" value="${escXml(label)}" style="edgeLabel;html=1;align=center;verticalAlign=middle;resizable=0;points=[];fontFamily=Arial;fontSize=11;fontColor=#111111;labelBackgroundColor=#FFFFFF;" vertex="1" connectable="0" parent="${escXml(cid)}">\n` +
        `          <mxGeometry${labelX}${labelY} relative="1" as="geometry"><mxPoint x="${ox}" y="${oy}" as="offset" /></mxGeometry>\n` +
        `        </mxCell>`
      );
    } else {
      this.cells.push(
        `        <mxCell id="${escXml(cid)}" value="${escXml(label)}" style="${escXml(style)}" edge="1" parent="1" source="${escXml(source)}" target="${escXml(target)}">\n` +
        `          <mxGeometry relative="1" as="geometry">${geomInner}</mxGeometry>\n` +
        `        </mxCell>`
      );
    }
    return cid;
  }

  /**
   * Adds a Gane-Sarson numbered DFD Process box (rounded rectangle with shaded top number strip).
   */
  dfdProcess(id, num, title, x, y, w = 170, h = 92) {
    this.vertex(id, num, x, y, w, h, STYLES.dfdProcessContainer);
    this.vertex(`${id}_body`, title, 0, 26, w, h - 26, STYLES.dfdProcessBody, id);
    return id;
  }

  /**
   * Adds a Gane-Sarson open-ended Data Store (left shaded D# box + open right label).
   */
  dfdStore(id, code, label, x, y, w = 210, h = 44) {
    this.vertex(id, '', x, y, w, h, STYLES.dfdStoreContainer);
    this.vertex(`${id}_code`, code, 0, 0, 38, h, STYLES.dfdStoreId, id);
    this.vertex(
      `${id}_lbl`,
      label,
      38,
      0,
      w - 38,
      h,
      'text;html=1;whiteSpace=wrap;align=left;verticalAlign=middle;spacingLeft=8;spacingRight=6;fontFamily=Arial;fontSize=11;fontColor=#111111;strokeColor=none;fillColor=none;',
      id
    );
    return id;
  }

  /**
   * Adds a Crow's Foot ERD table box with PK/FK rows.
   */
  erdTable(id, tableName, columns, x, y, w = 230) {
    const headerH = 28;
    const rowH = 21;
    const totalH = headerH + columns.length * rowH + 4;
    this.vertex(id, tableName, x, y, w, totalH, STYLES.erdTable);
    columns.forEach((col, i) => {
      const isPk = col.startsWith('PK ');
      this.vertex(
        `${id}_r${i}`,
        col,
        0,
        headerH + i * rowH,
        w,
        rowH,
        isPk ? STYLES.erdRowPk : STYLES.erdRow,
        id
      );
    });
    return { id, x, y, w, h: totalH };
  }

  toXml() {
    return `<?xml version="1.0" encoding="UTF-8"?>
<mxfile host="app.diagrams.net" modified="2026-12-08T00:00:00.000Z" agent="RepairLink Capstone Diagram Generator" version="24.7.17" type="device">
  <diagram id="${escXml(this.name.replace(/[^a-zA-Z0-9_-]/g, '_'))}" name="${escXml(this.name)}">
    <mxGraphModel dx="1422" dy="762" grid="1" gridSize="10" guides="1" tooltips="1" connect="1" arrows="1" fold="1" page="1" pageScale="1" pageWidth="${this.pageWidth}" pageHeight="${this.pageHeight}" background="#FFFFFF" math="0" shadow="0">
      <root>
        <mxCell id="0" />
        <mxCell id="1" parent="0" />
${this.cells.join('\n')}
      </root>
    </mxGraphModel>
  </diagram>
</mxfile>
`;
  }
}
