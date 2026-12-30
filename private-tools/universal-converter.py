"""Create flattened LibreOffice documents from extracted UTF-8 text.

This is called only by the authenticated PHP file tool.  It uses the bundled
LibreOffice Python/UNO runtime and never evaluates document macros.
"""
import os
import sys
import time
import subprocess
import socket
import shutil

import uno
from com.sun.star.beans import PropertyValue


def prop(name, value):
    item = PropertyValue()
    item.Name = name
    item.Value = value
    return item


def wait_port(port, process, timeout=25):
    deadline = time.time() + timeout
    while time.time() < deadline:
        if process.poll() is not None:
            raise RuntimeError("LibreOffice UNO service stopped unexpectedly")
        try:
            with socket.create_connection(("127.0.0.1", port), timeout=0.25):
                return
        except OSError:
            time.sleep(0.1)
    raise RuntimeError("LibreOffice UNO service did not start in time")


def connect(port):
    local = uno.getComponentContext()
    resolver = local.ServiceManager.createInstanceWithContext(
        "com.sun.star.bridge.UnoUrlResolver", local
    )
    return resolver.resolve(
        "uno:socket,host=127.0.0.1,port=%d;urp;StarOffice.ComponentContext" % port
    )


def save_writer(desktop, text, output, ext):
    doc = desktop.loadComponentFromURL(
        "private:factory/swriter", "_blank", 0, (prop("Hidden", True),)
    )
    try:
        doc.Text.setString(text)
        filters = {
            "docx": "Office Open XML Text",
            "odt": "writer8",
            "rtf": "Rich Text Format",
            "html": "HTML (StarWriter)",
            "txt": "Text",
        }
        doc.storeAsURL(uno.systemPathToFileUrl(output), (prop("FilterName", filters[ext]),))
    finally:
        try:
            doc.close(True)
        except Exception:
            pass


def save_calc(desktop, text, output, ext):
    doc = desktop.loadComponentFromURL(
        "private:factory/scalc", "_blank", 0, (prop("Hidden", True),)
    )
    try:
        sheet = doc.Sheets.getByIndex(0)
        if ext == "csv":
            import csv
            import io
            parsed = list(csv.reader(io.StringIO(text))) if text else [[]]
            if len(parsed) <= 50000:
                rows = parsed or [[""]]
            else:
                rows = [[text[i:i + 30000]] for i in range(0, len(text), 30000)]
        else:
            rows = [[text[i:i + 30000]] for i in range(0, len(text), 30000)]
        rows = rows[:50000]
        for row_index, row in enumerate(rows):
            for col_index, value in enumerate(row[:128]):
                cell = sheet.getCellByPosition(col_index, row_index)
                cell.setString(str(value)[:32000])
        filters = {
            "xlsx": "Calc MS Excel 2007 XML",
            "ods": "calc8",
            "csv": "Text - txt - csv (StarCalc)",
        }
        extra = [prop("FilterName", filters[ext])]
        if ext == "csv":
            extra.append(prop("FilterOptions", "44,34,76,1"))
        doc.storeAsURL(uno.systemPathToFileUrl(output), tuple(extra))
    finally:
        try:
            doc.close(True)
        except Exception:
            pass


def save_impress(desktop, text, output, ext):
    doc = desktop.loadComponentFromURL(
        "private:factory/simpress", "_blank", 0, (prop("Hidden", True),)
    )
    try:
        pages = doc.getDrawPages()
        while pages.getCount() > 1:
            pages.remove(pages.getByIndex(pages.getCount() - 1))
        chunks = [text[i:i + 25000] for i in range(0, len(text), 25000)] or [text]
        chunks = chunks[:200]
        for page_index, chunk in enumerate(chunks):
            page = pages.getByIndex(0) if page_index == 0 else pages.insertNewByIndex(page_index)
            shape = doc.createInstance("com.sun.star.drawing.TextShape")
            shape.setPosition(uno.createUnoStruct("com.sun.star.awt.Point", 1200, 1200))
            shape.setSize(uno.createUnoStruct("com.sun.star.awt.Size", 25000, 16000))
            page.add(shape)
            shape.getText().setString(chunk[:30000])
        filters = {"pptx": "Impress MS PowerPoint 2007 XML", "odp": "impress8"}
        doc.storeAsURL(uno.systemPathToFileUrl(output), (prop("FilterName", filters[ext]),))
    finally:
        try:
            doc.close(True)
        except Exception:
            pass


def main():
    if len(sys.argv) != 5:
        raise RuntimeError("Expected text path, output path, extension, and profile directory")
    text_path, output, ext, profile = sys.argv[1:]
    allowed = {"docx", "odt", "rtf", "html", "txt", "xlsx", "ods", "csv", "pptx", "odp"}
    if ext not in allowed:
        raise RuntimeError("Unsupported flattened output format")
    with open(text_path, "r", encoding="utf-8-sig", errors="replace") as handle:
        text = handle.read(5_000_000)
    if not text.strip():
        raise RuntimeError("The source contains no extractable text; scanned files need OCR")

    office = os.path.abspath(os.path.join(os.path.dirname(sys.executable), "soffice.com"))
    if not os.path.isfile(office):
        office = os.path.abspath(os.path.join(os.path.dirname(sys.executable), "soffice.exe"))
    if not os.path.isfile(office):
        raise RuntimeError("Bundled LibreOffice launcher was not found")
    port = 23000 + (os.getpid() % 20000)
    profile_url = uno.systemPathToFileUrl(os.path.abspath(profile))
    args = [office, "-env:UserInstallation=" + profile_url, "--headless", "--nologo",
            "--nodefault", "--nolockcheck", "--accept=socket,host=127.0.0.1,port=%d;urp;StarOffice.ServiceManager" % port]
    process = subprocess.Popen(args, stdin=subprocess.DEVNULL, stdout=subprocess.DEVNULL,
                               stderr=subprocess.DEVNULL, close_fds=True)
    desktop = None
    try:
        wait_port(port, process)
        ctx = connect(port)
        desktop = ctx.ServiceManager.createInstanceWithContext("com.sun.star.frame.Desktop", ctx)
        if ext in {"docx", "odt", "rtf", "html", "txt"}:
            save_writer(desktop, text, output, ext)
        elif ext in {"xlsx", "ods", "csv"}:
            save_calc(desktop, text, output, ext)
        else:
            save_impress(desktop, text, output, ext)
    finally:
        try:
            if desktop is not None:
                desktop.terminate()
            process.wait(timeout=3)
        except Exception:
            if process.poll() is None:
                process.kill()
                process.wait()
        try:
            profile_abs = os.path.abspath(profile)
            output_dir = os.path.abspath(os.path.dirname(output))
            if os.path.dirname(profile_abs) == output_dir:
                shutil.rmtree(profile_abs, ignore_errors=True)
        except Exception:
            pass


if __name__ == "__main__":
    main()
