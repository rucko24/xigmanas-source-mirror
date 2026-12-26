project = 'XigmaNAS'
author = 'XigmaNAS documentation contributors'
version = release = '15.2'

extensions = ['myst_parser', 'sphinx_copybutton']
myst_enable_extensions = ['colon_fence', 'deflist']
myst_heading_anchors = 3
exclude_patterns = ['_build']

html_theme = 'furo'
html_title = 'XigmaNAS documentation'
html_logo = '_static/logo.png'
html_static_path = ['_static']
# "Edit this page" on every page. To be changed when the documentation has its final repository.
html_theme_options = {
    'source_repository': 'https://github.com/rucko24/xigmanas-source-mirror/',
    'source_branch': 'docs',
    'source_directory': 'docs/',
}
