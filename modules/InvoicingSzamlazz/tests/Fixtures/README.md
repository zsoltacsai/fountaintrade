# Számlázz.hu XSD fixtures

These schemas were downloaded from the official Számlázz.hu XSD endpoints on 2026-12-02:

- `xmlszamlaxml.xsd`: https://www.szamlazz.hu/szamla/docs/xsds/agentxml/xmlszamlaxml.xsd
- `xmlszamlapdf.xsd`: https://www.szamlazz.hu/szamla/docs/xsds/agentpdf/xmlszamlapdf.xsd
- `xmlszamla.xsd`: https://www.szamlazz.hu/szamla/docs/xsds/agent/xmlszamla.xsd

The tests validate generated XML locally against these snapshots and do not fetch schemas during CI.
