import os

# rozszerzenia plików, które chcesz liczyć
extensions = {".php", ".css", ".js"}

total_lines = 0
total_chars = 0

for root, dirs, files in os.walk("."):  # "." oznacza folder główny
    for file in files:
        if any(file.endswith(ext) for ext in extensions):
            path = os.path.join(root, file)
            try:
                with open(path, "r", encoding="utf-8", errors="ignore") as f:
                    content = f.read()
                    lines = content.splitlines()
                    total_lines += len(lines)
                    total_chars += len(content)
            except Exception as e:
                print(f"⚠️ Nie mogę odczytać {path}: {e}")

print(f"📊 Łączna liczba linii: {total_lines}")
print(f"📊 Łączna liczba znaków: {total_chars}")
