// Render the login document independently of WebAssembly startup.
window.runtimeReady = import('../client.js')
window.runtimeReady.catch(error => console.error(error))
