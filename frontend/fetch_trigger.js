fetch('http://127.0.0.1:8000/api/trigger-news-fetch')
  .then(res => res.json())
  .then(data => console.log(data))
  .catch(err => console.error(err));
