const environment = config.environment;

const getAuthToken = () => {
    try {
        const raw = sessionStorage.getItem('app');
        if (!raw) return '';
        const parsed = JSON.parse(raw);
        return parsed?.token || '';
    } catch (e) {
        return '';
    }
};

const handleUnauthorized = (response, url = '') => {
    if (!response || response.status !== 401) return;
    const targetUrl = String(url || '');
    if (targetUrl.includes('/login/auth') || targetUrl.includes('/login/check')) return;
    try {
        sessionStorage.clear();
    } catch (e) {}
    if (typeof window !== 'undefined' && !window.location.pathname.endsWith('login.html')) {
        window.location.replace('login.html');
    }
};

const options = (method, key, token, params = {}) => {
    let opts = {};
    let oKeys = Object.keys(params);
    let oValues = Object.values(params);
    if (oKeys.length > 0) {
        let frmData = [];
        for (var i = 0; i < oKeys.length; i++) {
            let tmpKey = environment == 'production' && (config.debug == undefined || config.debug == false) ? btoa(oKeys[i]) : oKeys[i];
            let tmpValue = environment == 'production' && (config.debug == undefined || config.debug == false) ? btoa(oValues[i]) : oValues[i];
            if (typeof oValues[i] == 'object' || typeof oValues[i] == 'boolean' || typeof oValues[i] == 'number') tmpValue = environment == 'production' && (config.debug == undefined || config.debug == false) ? btoa(JSON.stringify(oValues[i])) : JSON.stringify(oValues[i]);
            frmData.push(`${encodeURIComponent(tmpKey)}=${encodeURIComponent(tmpValue ?? '')}`);
        }
        opts = {
            method: 'POST',
            body: frmData.join('&'),
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/x-www-form-urlencoded',
                'Authorization-Key': environment == 'production' && (config.debug == undefined || config.debug == false) ? btoa(key) : key,
                'X-Token': token || getAuthToken()
            }
        }
    } else {
        const effectiveToken = token || getAuthToken();
        if (method == 'get') {
            opts = {
                method: 'GET',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Authorization-Key': environment == 'production' && (config.debug == undefined || config.debug == false) ? btoa(key) : key,
                    'X-Token': effectiveToken
                }
            }
        } else if (method == 'post') {
            opts = {
                method: 'POST',
                body: '',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'Authorization-Key': environment == 'production' && (config.debug == undefined || config.debug == false) ? btoa(key) : key,
                    'X-Token': effectiveToken
                }
            }
        } else if (method == 'delete') {
            opts = {
                method: 'DELETE',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Authorization-Key': environment == 'production' && (config.debug == undefined || config.debug == false) ? btoa(key) : key,
                    'X-Token': effectiveToken
                }
            }
        }
    }
    return opts;
}
const queryString = (params) => {
    let pairs = {
        keys: Object.keys(params),
        values: Object.values(params)
    };
    let parameters = pairs.keys.map((i, k) => {
        return environment == 'production' && (config.debug == undefined || config.debug == false) ? `${btoa(i)}=${btoa(pairs.values[k])}` : `${i}=${pairs.values[k]}`;
    });
    return parameters.join('&');
}
const get = async(url) => {
    const key = config.auth_key;
    if (url.includes('undefined')) return false;
    try {
        let response = await fetch(url, options('get', key, getAuthToken()));
        handleUnauthorized(response, url);
        let results = await response.text();
        return environment == 'production' && (config.debug == undefined || config.debug == false) ? JSON.parse(atob(results)) : JSON.parse(results);
    } catch (err) {
        return {code: 421, status: err};
    }
}
const post = async(url, parameters) => {
    const key = config.auth_key;
    if (Object.values(parameters).includes(undefined)) return false;
    try {
        let response = await fetch(url, options('post', key, getAuthToken(), parameters));
        handleUnauthorized(response, url);
        let results = await response.text();
        return environment == 'production' && (config.debug == undefined || config.debug == false) ? JSON.parse(atob(results)) : JSON.parse(results);
    } catch (err) {
        return {code: 421, status: err};
    }
}
const del = async(url) => {
    const key = config.auth_key;
    if (url.includes('undefined')) return false;
    try {
        let response = await fetch(url, options('delete', key, getAuthToken()));
        handleUnauthorized(response, url);
        let results = await response.text();
        return environment == 'production' && (config.debug == undefined || config.debug == false) ? JSON.parse(atob(results)) : JSON.parse(results);
    } catch (err) {
        return {code: 421, status: err};
    }
}
const getAuthKeyHeader = () => {
    const key = config.auth_key;
    return environment == 'production' && (config.debug == undefined || config.debug == false) ? btoa(key) : key;
}
export const httpGet = async(url, params = {}) => {
 if (Object.keys(params).length > 0) {
  let query = queryString(params);
  url = `${url}?${query}`;
 }
 return await get(url);
}
export const httpPost = async(url, params = {}) => {
 return await post(url, params);
}
export const httpPostJson = async(url, params = {}) => {
 if (!url || url.includes('undefined')) return false;
 try {
  const response = await fetch(url, {
   method: 'POST',
   credentials: 'same-origin',
   headers: {
    'Accept': 'application/json',
    'Content-Type': 'application/json',
    'Authorization-Key': getAuthKeyHeader(),
    'X-Token': getAuthToken()
   },
   body: JSON.stringify(params)
  });
  handleUnauthorized(response, url);
  const results = await response.text();
  return environment == 'production' && (config.debug == undefined || config.debug == false) ? JSON.parse(atob(results)) : JSON.parse(results);
 } catch (err) {
  return {code: 421, status: err};
 }
}
export const httpPostFormData = async(url, formData) => {
 if (!url || url.includes('undefined')) return false;
 try {
  const response = await fetch(url, {
   method: 'POST',
   credentials: 'same-origin',
   headers: {
    'Accept': 'application/json',
    'Authorization-Key': getAuthKeyHeader(),
    'X-Token': getAuthToken()
   },
   body: formData
  });
  handleUnauthorized(response, url);
  const results = await response.text();
  return environment == 'production' && (config.debug == undefined || config.debug == false) ? JSON.parse(atob(results)) : JSON.parse(results);
 } catch (err) {
  return {code: 421, status: err};
 }
}
export const httpGetBlob = async(url, params = {}) => {
 if (Object.keys(params).length > 0) {
  const query = queryString(params);
  url = `${url}?${query}`;
 }
 const response = await fetch(url, {
  method: 'GET',
  credentials: 'same-origin',
  headers: {
   'Authorization-Key': getAuthKeyHeader(),
   'X-Token': getAuthToken()
  }
 });
 handleUnauthorized(response, url);
 const blob = await response.blob();
 return {
  ok: response.ok,
  status: response.status,
  blob,
  headers: response.headers
 };
}
export const httpDel = async(url, params = {}) => {
 return await del(url, params);
}
export const getUrlParams = async(urlString) => {
 let parameters = {};   
 let paramString = urlString.split('?')[1];
 let params_arr = paramString.split('&');
 for (let i = 0; i < params_arr.length; i++) {
  let pair = params_arr[i].split('=');
  let newObject = {};
  newObject[pair[0]] = pair[1];
  parameters = {...parameters, ...newObject};
 }
 return parameters;
}