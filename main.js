import {PHP,loadPHPRuntime,setPhpIniEntries} from '@php-wasm/universal'
import * as loader from './node_modules/@php-wasm/web-8-3/asyncify/php_8_3.js'
const php=new PHP(await loadPHPRuntime(loader,{locateFile:()=>loader.dependencyFilename}))
import {start} from './router.js'
await setPhpIniEntries(php,{allow_url_fopen:'Off',upload_max_filesize:'12M',post_max_size:'16M'})
await start(php,TEMPLATES)
