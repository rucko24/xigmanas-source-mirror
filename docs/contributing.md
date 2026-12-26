# Help with the documentation

You do not need to install anything, only a GitHub account.

## Correct a page

1. Click the pencil at the top of the page. The text opens on GitHub.
2. Change it and click **Commit changes**.
3. GitHub offers to create a *pull request*. Accept it.

A maintainer reads the change and publishes it. The website is updated by itself.

## How to write

The pages are text files in [Markdown](https://commonmark.org/help/):

```markdown
## A title

Some text with **bold** and a [link](zfs.md).

1. First step
2. Second step
```

- Write short sentences. Many readers do not speak English as their first language.
- Write the path of a page like this: **Disks > ZFS > Datasets**.
- Never publish real passwords, keys or public addresses.

## See the result on your computer

This is optional.

```sh
python3 -m venv venv
venv/bin/pip install -r docs/requirements.txt
venv/bin/sphinx-build -W docs docs/_build/html
```
